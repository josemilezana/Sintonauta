(() => {
'use strict';
const $=id=>document.getElementById(id);
const paths={
    add:'<circle cx="12" cy="12" r="8.5"/><path d="M12 8v8m-4-4h8"/>',
    favorite:'<path d="M20.4 4.9a5.2 5.2 0 0 0-7.4 0L12 6l-1.1-1.1a5.2 5.2 0 0 0-7.4 7.3L12 21l8.4-8.8a5.2 5.2 0 0 0 0-7.3Z"/>',
    download:'<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>',
    done:'<path d="m4 12 5 5L20 6"/>'
};
function icon(kind){
    return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'+paths[kind]+'</svg>';
}
const favorites=new Map(), saving=new Set();
let revision=-1, loading;
const acct=JSON.parse($('account-data').textContent);
const channel='BroadcastChannel' in window ? new BroadcastChannel('radioapp.favorites.'+acct.id) : null;
function adopt(result){
    if (result.revision<revision) return;
    revision=result.revision;favorites.clear();
    result.favorites.forEach(ep=>favorites.set(ep.id,ep));
    refresh();document.dispatchEvent(new Event('radio-favorites-change'));
}
function fetchFavorites(){
    if(!loading) loading=RadioPodcastLibrary.request('favorites',{operation:'read'}).then(adopt).finally(()=>{loading=null;});
    return loading;
}
if (channel) channel.onmessage=()=>fetchFavorites().catch(()=>{});
function fields(show,ep){return {show:show.id,episode:ep.id,page:ep.page||1,...RadioDownloads.fields(ep.id)};}
function label(button,value){
    button.title=value;button.setAttribute('aria-label',value);
}
function paint(button){
    const id=button.dataset.episode;
    if(button.dataset.kind==='favorite'){
        const on=favorites.has(id);
        label(button,on?'Quitar de favoritos':'Añadir a favoritos');
        button.setAttribute('aria-pressed',String(on));button.disabled=!id || saving.has(id);
    }else if(button.dataset.kind==='download'){
        const on=RadioDownloads.has(id), busy=RadioDownloads.busy(id);
        const text=on?'Descargado':busy?'Descargando…':'Descargar';
        if(button.dataset.state!==text){
            button.innerHTML=icon(on?'done':'download');
            if(button.classList.contains('with-label')) button.append(document.createTextNode(text));
            button.dataset.state=text;
        }
        label(button,on?'Descargado en este dispositivo':busy?'Descargando episodio':'Descargar episodio');
        button.disabled=!id || on || busy;
    }
}
function refresh(root=document){
    root.querySelectorAll('button[data-kind]').forEach(paint);
}
async function toggleFavorite(show,ep){
    if (saving.has(ep.id)) return;
    saving.add(ep.id);refresh();
    try {
        if(revision<0) await fetchFavorites();
        const result=await RadioPodcastLibrary.request('favorites',{operation:favorites.has(ep.id)?'remove':'add',...fields(show,ep)});
        adopt(result);channel?.postMessage('changed');
    } finally {saving.delete(ep.id);refresh();}
}
function wire(button,kind,getItem,feedback){
    button.type='button';button.dataset.kind=kind;button.innerHTML=icon(kind);
    button.onclick=async()=>{
        const item=getItem(); if(!item) return;
        try {
            feedback.textContent='';
            if(kind==='favorite') await toggleFavorite(item.podcast,item.episode);
            else {
                await RadioDownloads.download(item.podcast,item.episode);
                if(RadioDownloads.has(item.episode.id))feedback.textContent='Episodio guardado en Mis descargas.';
            }
        }catch(e){feedback.textContent=e.message || 'No se pudo guardar el episodio. Vuelve a intentarlo.';}
    };
}
function actions(podcast,episode){
    const panel=document.createElement('div'), bar=document.createElement('div'),feedback=document.createElement('p');
    bar.className='episode-actions';feedback.className='episode-action-note';feedback.setAttribute('role','status');
    const item=()=>({podcast,episode});
    const playable=!!episode.url && !episode.restricted;
    if(playable){
        const add=document.createElement('button');add.type='button';add.className='episode-add action-icon';add.innerHTML=icon('add');
        label(add,'Añadir a lista');add.onclick=()=>RadioPodcastLibrary.add(podcast,episode);bar.append(add);
    }
    const fav=document.createElement('button');fav.className='favorite-action action-icon';
    wire(fav,'favorite',item,feedback);fav.dataset.episode=episode.id;paint(fav);bar.append(fav);
    if(RPSource.canDownload(podcast,episode)){
        const dl=document.createElement('button');dl.className='download-action action-icon with-label';
        wire(dl,'download',item,feedback);dl.dataset.episode=episode.id;paint(dl);bar.append(dl);
    }
    panel.append(bar);
    if(window.SnPodcastTools)panel.append(window.SnPodcastTools.actions(podcast,episode,feedback));
    panel.append(feedback);return panel;
}
const playerFavorite=$('player-favorite'),playerDownload=$('player-download'),feedback=$('player-action-status');
const playerItem=()=>window.RadioPlayer.item;
wire(playerFavorite,'favorite',playerItem,feedback);wire(playerDownload,'download',playerItem,feedback);
function syncPlayer(){
    const item=playerItem(), ep=item?.episode;
    if(playerFavorite.dataset.episode!==(ep?.id || '')) feedback.textContent='';
    playerFavorite.dataset.episode=ep?.id || '';
    playerDownload.hidden=!RPSource.canDownload(item?.podcast,ep);
    playerDownload.dataset.episode=playerDownload.hidden ? '' : ep.id;
    paint(playerFavorite);paint(playerDownload);
}
document.addEventListener('radio-download-change',()=>refresh());
document.addEventListener('radio-player-change',syncPlayer);
document.addEventListener('radio-player-item',syncPlayer);
window.RadioEpisodeActions={actions,refresh,fetchFavorites,favorites:()=>[...favorites.values()]};
syncPlayer();fetchFavorites().catch(()=>{});
})();
