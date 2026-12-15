(() => {
'use strict';
const $=id=>document.getElementById(id);
const dialog=$('playlist-dialog'), content=$('list-content'), feedback=$('list-feedback');
const elem=(tag,text,cls)=>{const el=document.createElement(tag); if (text) el.textContent=text; if (cls) el.className=cls; return el};
function button(text,run,aria) {
    const b=elem('button',text,'quiet'); b.type='button';
    if (aria) b.setAttribute('aria-label',aria);
    b.addEventListener('click',run); return b;
}
async function request(action,fields) {
    const body=new URLSearchParams({...fields,csrf:$('directory-dialog').dataset.csrf});
    const response=await fetch('index.php?account='+action,{method:'POST',body,credentials:'same-origin'});
    const data=await response.json();
    if (!response.ok) {
        const error=new Error(data.error || 'No se pudo completar la operación.');
        error.status=response.status;
        throw error;
    }
    return data;
}

let lists=[], selected=null, candidate=null, busy=false, generation=0;
let view='lists', ordering=false;
function listFeed(list) {
    return {show:{id:'list-'+list.id,name:list.name},playlist:true,listenQueue:!!list.queue,listId:list.id,episodes:list.episodes.slice(),firstPage:1,hasOlder:false};
}
function collectionFeed(kind) {
    const name=kind==='favorites'?'Mis favoritos':'Mis descargas';
    const episodes=kind==='favorites'?RadioEpisodeActions.favorites():RadioDownloads.episodes();
    const current=window.RadioPlayer.feed;
    if(current?.collection===kind){current.episodes=episodes;window.RadioPlayer.queueChanged(current);return current;}
    return {show:{id:kind,name},collection:kind,playlist:true,episodes,firstPage:1,hasOlder:false};
}
function activeList(list){
    const playing=window.RadioPlayer.feed;
    if (playing?.playlist && playing.show.id==='list-'+list.id) {
        playing.episodes=listFeed(list).episodes;
        return playing;
    }
    return listFeed(list);
}
function summarise(n) { return n+' '+(n===1?'episodio':'episodios'); }
function episodeCards(source,list=null) {
    const tracks=elem('div','','library-episodes');
    const eps=source.episodes;
    eps.forEach((ep,index)=>{
        const row=RadioPodcasts.episodeRow(ep,source,()=>dialog.close());
        row.dataset.track=ep.id;
        const edit=elem('div','','track-tools');
        if(list && ordering){
            if(list.queue){
                row.draggable=true;row.classList.add('sn-queue-drag');
                row.addEventListener('dragstart',e=>{e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',ep.id);});
                row.addEventListener('dragover',e=>{e.preventDefault();e.dataTransfer.dropEffect='move';row.classList.add('sn-queue-dragover');});
                row.addEventListener('dragleave',()=>row.classList.remove('sn-queue-dragover'));
                row.addEventListener('drop',e=>{e.preventDefault();row.classList.remove('sn-queue-dragover');const id=e.dataTransfer.getData('text/plain');if(id===ep.id||!eps.some(t=>t.id===id))return;const bounds=row.getBoundingClientRect();run(()=>change({operation:'move',list:list.id,episode:id,anchor:ep.id,side:e.clientY<bounds.top+bounds.height/2?'before':'after'}));});
            }
            for(const delta of [-1,1]){
                const earlier=delta===-1;
                const move=button(earlier?'↑':'↓',()=>run(async()=>{
                    await change({operation:'move',list:list.id,episode:ep.id,anchor:eps[index+delta].id,side:earlier?'before':'after'});
                    const controls=Array.from(content.querySelectorAll('[data-track="'+ep.id+'"] .track-tools button:not(:disabled)'));
                    (controls.find(b=>b.dataset.step===String(delta)) || controls[0])?.focus();
                    feedback.textContent='Orden guardado.';
                }),(earlier?'Subir ':'Bajar ')+ep.title);
                move.dataset.step=String(delta);move.disabled=!eps[index+delta];edit.append(move);
            }
        }
        if(list) {
            const remove=button('Quitar',()=>run(()=>change({operation:'remove',list:list.id,episode:ep.id})),'Quitar de la lista '+ep.title);
            if(ordering) edit.append(remove); else row.querySelector('.episode-detail').append(remove);
        }
        if(source.collection==='downloads'){
            const remove=button('Eliminar descarga',()=>run(async()=>{
                await RadioDownloads.remove(ep.id);feedback.textContent='Descarga eliminada de este dispositivo.';
            }),'Eliminar descarga de '+ep.title);
            row.querySelector('.episode-detail').append(remove);
        }
        if(edit.childElementCount) row.append(edit);
        tracks.append(row);
    });
    content.append(tracks);
    RadioPodcasts.syncEpisodeButtons();
}
function unavailableDownloads(){
    const old=RadioDownloads.unavailable();
    if(!old.length)return;
    const section=elem('section','','unavailable-downloads');
    section.append(elem('p','Restricción de la fuente o de la instalación. Puedes eliminar estas copias anteriores sin quitar los episodios de tus listas.'));
    for(const ep of old){
        const row=elem('div','','playlist-row');
        const name=elem('div');
        name.append(elem('strong',ep.displayTitle || ep.title),elem('small',ep.show?.name || 'iVoox'));
        row.append(name,button('Eliminar descarga',()=>run(async()=>{
            await RadioDownloads.remove(ep.id);
            feedback.textContent='Descarga eliminada de este dispositivo.';
        }),'Eliminar descarga de '+ep.title));
        section.append(row);
    }
    content.append(section);
}
function draw() {
    content.replaceChildren();
    const special=view!=='lists';
    $('playlist-title').textContent=special?(view==='favorites'?'Mis favoritos':'Mis descargas'):(candidate?'Añadir a lista':'Mis listas');
    const list=lists.find(l=>l.id===selected);
    if(list?.queue&&!candidate)$('playlist-title').textContent='Escuchar después';
    $('list-create').hidden=special || !!list;
    if(special){
        const source=collectionFeed(view);
        if(view==='downloads' && !source.episodes.length && RadioDownloads.unavailable().length){
            unavailableDownloads();return;
        }
        if(!source.episodes.length){
            content.append(elem('p',view==='favorites'?'Pulsa el corazón de un episodio para guardarlo aquí.':'Los episodios que descargues se guardarán en este dispositivo.'));
        }else{
            const play=button('Reproducir',()=>{window.RadioPlayer.playList(collectionFeed(view));dialog.close();});
            play.disabled=!source.episodes.some(e=>e.url && !e.restricted);
            content.append(play);episodeCards(source);
            if(view==='downloads') unavailableDownloads();
        }
        return;
    }
    if (candidate || !list) {
        if (candidate){
            content.append(elem('p',candidate.episode.displayTitle || candidate.episode.title,'list-candidate'));
            const q=lists.find(l=>l.queue),row=elem('div','','playlist-row'),name=elem('div');
            name.append(elem('strong','Escuchar después'),elem('small',q?summarise(q.episodes.length):'Cola unificada'));
            const already=q?.episodes.some(e=>e.id===candidate.episode.id);
            const add=button(already?'Añadido':'Añadir a cola',()=>run(async()=>{await addQueue(candidate.podcast,candidate.episode);draw();feedback.textContent='Episodio añadido a Escuchar después.';}));add.disabled=!!already;row.append(name,add);content.append(row);
        }
        if (!lists.some(l=>!l.queue)) content.append(elem('p','Crea tu primera lista para reunir episodios de distintos podcasts.'));
        for (const l of lists.filter(l=>!l.queue)) {
            const row=elem('div','','playlist-row'), label=elem('div');
            label.append(elem('strong',l.name),elem('small',summarise(l.episodes.length)));
            const added=candidate && l.episodes.some(e=>e.id===candidate.episode.id);
            const action=button(candidate?(added?'Añadido':'Añadir'):'Abrir',()=>{
                if (candidate) run(()=>addTo(l.id));
                else {selected=l.id;ordering=false; feedback.textContent=''; draw();}
            },(candidate?'Añadir a ':'Abrir ')+l.name);
            action.disabled=!!added; row.append(label,action); content.append(row);
        }
        return;
    }
    const source=activeList(list);
    const head=elem('div','','playlist-actions');
    const play=button(list.queue?'Reproducir cola':'Reproducir lista',()=>{
        if (busy) return;
        window.RadioPlayer.playList(activeList(list)); dialog.close();
    });
    play.disabled=list.queue?!source.episodes.some(e=>e.url&&!e.restricted&&!RPPrivacy.blocked(e.show||source.show,e)&&!SN.banned(e.show||source.show,e)):!source.episodes.length;
    head.append(button('← Mis listas',()=>{selected=null;feedback.textContent='';draw()}),play);
    if(source.episodes.length>1){
        const order=button(ordering?'Listo':'Ordenar',()=>{ordering=!ordering;draw();content.querySelector('.track-order')?.focus();});
        order.classList.add('track-order');order.setAttribute('aria-pressed',String(ordering));head.append(order);
    }
    content.append(elem('h3',list.name),head);
    if(list.queue)content.append(elem('p','Se reproduce en orden, de arriba abajo. Ordena arrastrando o con las flechas. Los episodios permanecen hasta que los quites.','sn-pt-note'));
    if (!source.episodes.length) content.append(elem('p','Pulsa el botón + de un episodio para añadirlo a esta lista.'));
    episodeCards(source,list);
    content.append(button(list.queue?'Vaciar cola':'Eliminar lista',()=>{
        if(confirm(list.queue?'¿Vaciar Escuchar después?':'¿Eliminar la lista «'+list.name+'»?'))run(async()=>{
            await change({operation:list.queue?'clear_queue':'delete',list:list.id});
            if(!list.queue)selected=null;feedback.textContent=list.queue?'Cola vacía.':'Lista eliminada.';draw();
        });
    }));
}
function adopt(data) {
    lists=data.lists;
    const source=window.RadioPlayer.feed;
    if (source?.listId) {
        const owner=lists.find(l=>'list-'+l.id===source.show.id);
        source.episodes=owner ? listFeed(owner).episodes : [];
        window.RadioPlayer.queueChanged(source);
    }
}
async function change(fields) {
    const result=await request('playlists',fields);
    adopt(result); draw(); return result;
}
function episodeFields() {
    return {show:candidate.podcast.id,episode:candidate.episode.id,page:candidate.episode.page || 1,...RadioDownloads.fields(candidate.episode.id)};
}
async function addTo(listId) {
    await change({operation:'add',list:listId,...episodeFields()});
    feedback.textContent='Episodio añadido a «'+lists.find(l=>l.id===listId).name+'».';
}
async function run(fn) {
    if (busy) return;
    busy=true; dialog.setAttribute('aria-busy','true'); $('list-create').querySelector('button').disabled=true;
    try { await fn(); }
    catch (ex) {feedback.textContent=ex.message || 'No se pudo guardar el cambio.';}
    finally {busy=false; dialog.removeAttribute('aria-busy'); $('list-create').querySelector('button').disabled=false;}
}
async function open(item=null,section='lists') {
    view=section==='queue'?'lists':section;ordering=false;candidate=item;selected=null; feedback.textContent='Cargando listas…'; content.replaceChildren();
    $('list-name').value=''; $('playlist-title').textContent=item?'Añadir a lista':'Mis listas';
    if(!dialog.open) dialog.showModal();
    $('playlist-title').textContent=view==='favorites'?'Mis favoritos':view==='downloads'?'Mis descargas':item?'Añadir a lista':'Mis listas';
    $('list-create').hidden=view!=='lists';
    $('playlist-title').focus();
    $('list-create').querySelector('button').disabled=true;
    const version=++generation;
    try {
        if(view==='favorites') await RadioEpisodeActions.fetchFavorites();
        else if(view==='downloads') await RadioDownloads.ready;
        const data=['lists','queue'].includes(section) ? await request('playlists',{operation:section==='queue'?'queue_read':'read'}) : null;
        if (version!==generation || !dialog.open) return;
        if(data){adopt(data);if(section==='queue')selected=data.list;} feedback.textContent=''; draw();
    } catch (ex) {if (version===generation) feedback.textContent=ex.message;}
    finally {if (version===generation) $('list-create').querySelector('button').disabled=false;}
}
$('list-create').addEventListener('submit',event=>{
    event.preventDefault();
    run(async()=>{
        const name=$('list-name').value;
        const result=await change(candidate ? {operation:'create_add',name,...episodeFields()} : {operation:'create',name});
        $('list-name').value='';
        if (candidate) feedback.textContent='Episodio añadido a «'+name.trim()+'».';
        else {selected=result.list; feedback.textContent='Lista creada.'; draw();}
    });
});
$('lists-open').onclick=()=>open();
$('sn-queue-open').onclick=()=>open(null,'queue');
async function addQueue(podcast,episode){const result=await request('playlists',{operation:'queue_add',show:podcast.id,episode:episode.id,page:episode.page||1,...RadioDownloads.fields(episode.id)});adopt(result);return result;}
$('favorites-open').onclick=()=>open(null,'favorites');
$('downloads-open').onclick=()=>open(null,'downloads');
for(const [event,kind] of [['radio-favorites-change','favorites'],['radio-download-change','downloads']]){
    document.addEventListener(event,()=>{
        if(window.RadioPlayer.feed?.collection===kind) collectionFeed(kind);
        if(dialog.open && view===kind) draw();
    });
}
$('lists-close').onclick=()=>dialog.close();
dialog.addEventListener('close',()=>{generation++;content.replaceChildren();});

const badges=new Map();
let visitId=0;
const account=JSON.parse($('account-data').textContent);
const channel='BroadcastChannel' in window ? new BroadcastChannel('radioapp-news-'+account.id) : null;

function subscriptions(ids) {
    const keep=new Set(ids);
    for (const id of badges.keys()) if (!keep.has(id)) badges.delete(id);
    for (const id of keep) if (!badges.has(id)) badges.set(id,{count:0,revision:-1,opening:0});
}
function updateBadge(id,data,state) {
    if (!state || badges.get(id)!==state || !Number.isInteger(data.count) || data.revision<state.revision) return;
    if(data.covers?.length)document.dispatchEvent(new CustomEvent('radio-feed-art',{detail:{id,urls:data.covers,ivoox:data.ivoox}}));
    state.count=data.count; state.revision=data.revision;
    paintBadge(id);
}
function paintBadge(id) {
    const state=badges.get(id);
    const card=document.querySelector('#podcast-catalog [data-id="'+CSS.escape(id)+'"]');
    if (!card || !state) return;
    const badge=card.querySelector('.pod-unread');
    const count=state.opening ? 0 : state.count;
    badge.textContent=String(count); badge.hidden=count===0;
    badge.style.setProperty('--digits',String(count).length);
    const label=count===1?'1 episodio nuevo':count+' episodios nuevos';
    badge.title=label;
    card.querySelector('.station-play').setAttribute('aria-label','Ver episodios de '+card.querySelector('strong').textContent+(count?' · '+label:''));
}
if (channel) channel.onmessage=event=>{
    const {id,count,revision}=event.data || {};
    updateBadge(id,{count,revision},badges.get(id));
};
async function opened(id) {
    const state=badges.get(id);
    if (!state) return;
    state.opening++; paintBadge(id);
    try {
        const data=await request('pod_news',{show:id,operation:'opened'});
        if(data.blocked)return;
        updateBadge(id,data,state);
        channel?.postMessage({id,count:data.count,revision:data.revision});
    } catch {
        $('news-status').textContent='No se pudo guardar la lectura de este podcast. Vuelve a abrir sus episodios para reintentar.';
    } finally {state.opening--; paintBadge(id);}
}
async function visit(ids) {
    const visit=++visitId;
    subscriptions(ids); $('news-status').textContent='';
    let cursor=0, failed=0;
    const active=()=>visit===visitId && !$('podcast-panel').hidden;
    async function worker() {
        while (active() && cursor<ids.length) {
            const id=ids[cursor++], state=badges.get(id);
            if (!state) continue;
            try {
                const data=await request('pod_news',{show:id});
                if(data.blocked)continue;
                updateBadge(id,data,state);
                if (data.deferred) failed++;
            } catch { failed++; }
        }
    }
    await Promise.all([worker(),worker()]);
    if (active() && failed) $('news-status').textContent='Quedan podcasts por comprobar. Se revisarán en la próxima visita.';
}
async function resume(mark) {
    const data=await request('playlists',{operation:'read'});
    const list=data.lists.find(l=>l.id===mark.list);
    if (!list) return null;
    const feed=listFeed(list), episode=feed.episodes.find(e=>e.id===mark.episode && e.show.id===mark.show);
    return episode ? {feed,episode} : null;
}
window.RadioPodcastLibrary={request,add:(podcast,episode)=>open({podcast,episode}),addQueue,visit,subscriptions,opened,paintBadge,resume};
})();
