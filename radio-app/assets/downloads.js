(() => {
'use strict';
const byId=id=>document.getElementById(id);
const base=new URL('./',location.href), key='radioapp.device.'+base.pathname;
const accountData=byId('account-data');
const offline=Boolean(byId('offline-episodes'));
if(offline && location.hash==='#sesion-cerrada'){
    document.querySelector('h1').textContent='Sesión cerrada';byId('offline-status').textContent='';return;
}
const account=accountData && JSON.parse(accountData.textContent);
const active=new Map(), saved=new Map();
document.addEventListener('sintonauta-invalidate',()=>{if(!closed)end().catch(()=>{});});
let database, owner, closed=false, ready;
function marker(){
    try {return JSON.parse(localStorage.getItem(key));} catch {return null;}
}
function db(){
    if (!database) database=new Promise((resolve,reject)=>{
        const open=indexedDB.open('radioapp.audio.'+base.pathname,1);
        open.onupgradeneeded=()=>{
            const metadata=open.result.createObjectStore('episodes',{keyPath:['owner','id']});
            metadata.createIndex('owner','owner');
            open.result.createObjectStore('audio');
        };
        open.onsuccess=()=>{open.result.onversionchange=()=>open.result.close(); resolve(open.result);};
        open.onerror=()=>reject(open.error);
    });
    return database;
}
async function transact(names,mode,work){
    const store=await db();
    return new Promise((resolve,reject)=>{
        const tx=store.transaction(names,mode);
        let request;
        tx.oncomplete=()=>resolve(request?.result);
        tx.onerror=tx.onabort=()=>reject(tx.error || new Error('No se pudo guardar el audio en este dispositivo.'));
        try {request=work(tx);} catch(e){tx.abort();reject(e);}
    });
}
function clearGuest(id,manual=false){
    if (!id || (!manual && !id.startsWith('guest-'))) return Promise.resolve();
    try {for(const name of Object.keys(localStorage)) if(name.startsWith('radioapp.'+id+'.')) localStorage.removeItem(name);} catch {}
    return transact(['episodes','audio'],'readwrite',tx=>{
        const cursor=tx.objectStore('episodes').index('owner').openKeyCursor(id);
        cursor.onsuccess=()=>{
            const item=cursor.result;
            if (!item) return;
            tx.objectStore('episodes').delete(item.primaryKey);
            tx.objectStore('audio').delete(item.primaryKey);item.continue();
        };
    });
}
function announce(){document.dispatchEvent(new Event('radio-download-change'));}
async function reload(){
    if (!owner || closed) return;
    const rows=await transact(['episodes'],'readonly',tx=>tx.objectStore('episodes').index('owner').getAll(owner));
    if (closed) return;
    saved.clear();
    rows.sort((a,b)=>b.at-a.at).forEach(record=>saved.set(record.id,record));
    announce();
}
function end(){
    closed=true;
    for (const controller of active.values()) controller.abort();
    active.clear(); saved.clear();
    const previous=marker();
    if (previous?.id===owner) {
        try {localStorage.removeItem(key);sessionStorage.removeItem(key);} catch {}
    }
    announce();
    if (owner?.startsWith('guest-')) {
        try {
            for (const name of Object.keys(sessionStorage))
                if (name.startsWith('radioapp.'+owner+'.')) sessionStorage.removeItem(name);
        } catch {}
        return clearGuest(owner).catch(()=>{});
    }
    return Promise.resolve();
}
let identity=marker();
if (account) {
    owner=account.id;
    try {
        if (localStorage.getItem(key+'.logout')===account.deviceSession){
            // No dejes una página vacía si se restaura una vista cerrada sin red.
            for(const child of document.body.children) child.hidden=true;
            const notice=document.createElement('main');
            notice.className='gate';
            notice.textContent='Sesión cerrada. ';
            const link=document.createElement('a');
            link.textContent='Volver a Sintonauta';link.href='./';notice.append(link);
            document.body.append(notice);
            if(!navigator.onLine){location.replace('descargas.html#sesion-cerrada');return;}
            HTMLFormElement.prototype.submit.call(byId('logout-form'));return;
        }
        localStorage.removeItem(key+'.logout');
    } catch {}
    if (identity?.guest && identity.id!==owner) clearGuest(identity.id).catch(()=>{});
    function renew(){
        const record={id:owner,guest:account.guest,token:account.deviceSession,until:Math.min(account.sessionEnd*1000,Date.now()+43200000)};
        try {localStorage.setItem(key,JSON.stringify(record));sessionStorage.setItem(key,record.token);} catch {}
    }
    if(identity?.id===owner){renew();SN.remember();}
    else if(identity){try{localStorage.removeItem(key);}catch{}}
    document.addEventListener('radio-presence-confirmed',()=>{if (!closed && marker()?.token===account.deviceSession) renew();});
    window.addEventListener('pageshow',e=>{if(e.persisted && marker()?.token!==account.deviceSession) location.replace('./');});
    byId('logout-form').addEventListener('submit',e=>{
        if (closed) return;
        try {localStorage.setItem(key+'.logout',account.deviceSession);} catch {}
        if(!navigator.onLine){
            e.preventDefault();end().finally(()=>location.replace('descargas.html#sesion-cerrada'));return;
        }
        if (!account.guest) {end();return;}
        e.preventDefault();
        const form=e.currentTarget;
        end().finally(()=>HTMLFormElement.prototype.submit.call(form));
    });
    const activate=()=>{
        if(closed)return;
        renew();SN.remember();
        if('serviceWorker' in navigator)navigator.serviceWorker.register('downloads-worker.js').catch(()=>{});
    };
    document.addEventListener('radio-download-change',()=>{if(saved.size)activate();});
    if(matchMedia('(display-mode: standalone)').matches || navigator.standalone)activate();
    else if('serviceWorker' in navigator)navigator.serviceWorker.getRegistration('./').then(r=>{if(r?.active?.scriptURL===new URL('downloads-worker.js',base).href)r.update().catch(()=>{});}).catch(()=>{});
} else if (offline) {
    let guestToken;
    try {guestToken=sessionStorage.getItem(key);} catch {}
    if (identity?.until>Date.now() && (!identity.guest || guestToken===identity.token)) owner=identity.id;
} else {
    if (identity) {
        if (identity.guest) clearGuest(identity.id).catch(()=>{});
        try {localStorage.removeItem(key);} catch {}
    }
    try {localStorage.removeItem(key+'.logout');} catch {}
    return;
}
const channel='BroadcastChannel' in window ? new BroadcastChannel(key+'.downloads') : null;
if (channel) channel.onmessage=e=>{if(e.data===owner && !closed) reload().catch(()=>{});};
window.addEventListener('storage',e=>{
    if (e.key===key && owner && marker()?.token!==(account?.deviceSession || identity?.token)) {
        document.dispatchEvent(new Event("sintonauta-invalidate"));
        closed=true; for (const c of active.values()) c.abort();
        const player=byId('audio') || byId('offline-audio'); player?.pause();
        if (e.newValue) {location.replace('./');return;}
        location.replace('descargas.html#sesion-cerrada');
    }
});
function changed(){announce();channel?.postMessage(owner);}
async function audioUrl(id){
    if (closed || !offlineAllowed(saved.get(id))) return null;
    const blob=await transact(['audio'],'readonly',tx=>tx.objectStore('audio').get([owner,id]));
    return blob && !closed ? URL.createObjectURL(blob) : null;
}
async function remove(id){
    await transact(['episodes','audio'],'readwrite',tx=>{
        tx.objectStore('episodes').delete([owner,id]);tx.objectStore('audio').delete([owner,id]);
    });
    saved.delete(id);changed();
}
async function audioBlob(response){
    if (response.status!==200) throw new Error('No se recibió el audio completo.');
    const type=(response.headers.get('content-type')||'').split(';')[0].trim();
    if (type && !/^(?:audio\/[\w.+-]+|video\/(?:mp4|webm)|application\/(?:ogg|mp4|octet-stream|x-download)|binary\/octet-stream)$/i.test(type))
        throw new Error('El editor no ha devuelto un archivo de audio.');
    const limit=512*1024*1024;
    if(!response.body || Number(response.headers.get('content-length'))>limit)throw new Error('El archivo supera el límite local.');
    const reader=response.body.getReader(),chunks=[];let total=0;
    for(;;){
      const {value,done}=await reader.read();if(done)break;
      total+=value.byteLength;if(total>limit){await reader.cancel();throw new Error('El archivo supera el límite local.');}
      chunks.push(value);
    }
    const blob=new Blob(chunks,{type});
    if (!blob.size || /^\s*(?:<|\{|\[|#EXTM3U)/i.test(await blob.slice(0,40).text())) throw new Error('El archivo recibido no contiene audio.');
    return blob;
}
const onlineOnly='Los episodios de iVoox solo se pueden escuchar con conexión.';
function offlineAllowed(record){
    return !!record && !SN.banned(record.episode?.show,record.episode) && !SN.domain(record.episode?.url,"sin-descarga") && !RPSource.related(record.episode?.show,record.episode);
}
async function download(show,episode){
    if (RPSource.related(show,episode)) throw new Error(onlineOnly);
    await ready;
    try {await db();} catch {throw new Error('El navegador no permite guardar audio en este dispositivo.');}
    const id=episode.id;
    if (!owner || closed) throw new Error('Vuelve a entrar para descargar.');
    if (saved.has(id) || active.has(id)) return;
    const controller=new AbortController();active.set(id,controller);announce();
    try {
        if (!episode.url || episode.restricted) throw new Error('Este episodio solo está disponible en la web del editor.');
        if(!SN.download(show,episode))throw new Error('Descarga sin permiso acreditado.');
        const proof=await RadioPodcastLibrary.request('download_reference',{show:show.id,episode:id,page:episode.page||1});
        const item=JSON.parse(proof.download_record);
        if(!proof.download_signature||item.id!==id||item.url!==episode.url||item.show?.id!==show.id||!SN.download(item.show,item))throw new Error('Vuelve a consultar la ficha del episodio.');
        if(closed || controller.signal.aborted)return;
        let response,blob;
        try {
            // Solo el destino acreditado, sin redirecciones. Ningún audio se recupera mediante PHP.
            response=await fetch(episode.url,{redirect:'error',mode:'cors',credentials:'omit',referrerPolicy:'no-referrer',cache:'no-store',signal:controller.signal});
            if(RPSource.host(response.url)){
                controller.abort();
                throw new Error(onlineOnly);
            }
            blob=await audioBlob(response);
        } catch(error) {
            if (controller.signal.aborted) throw error;
            throw new Error('No se pudo descargar directamente. Prueba a escucharlo o abre la web del editor.');
        }
        if (closed || controller.signal.aborted) return;
        if(RPSource.related(show,episode))throw new Error(onlineOnly);
        if(closed || controller.signal.aborted) return;
        const record={owner,id,at:Date.now(),size:blob.size,episode:{...episode,show},proof};
        await transact(['episodes','audio'],'readwrite',tx=>{
            tx.objectStore('audio').put(blob,[owner,id]);tx.objectStore('episodes').put(record);
        });
        if (closed) {if (account.guest) await clearGuest(owner);return;}
        saved.set(id,record);changed();
    } catch (error) {
        if (closed) return;
        if (error.name==='QuotaExceededError') throw new Error('No hay espacio en este dispositivo. Quita una descarga y reintenta.');
        if (error.message) throw error;
        throw new Error('No se pudo guardar la descarga.');
    } finally {active.delete(id);announce();}
}
async function existing(){
 if(typeof indexedDB.databases==='function'){
   try{const all=await indexedDB.databases();if(!all.some(x=>x.name==='radioapp.audio.'+base.pathname))return;}catch{}
 }
 return reload();
}
async function clearLocal(){
 if(!owner||closed)throw new Error('Vuelve a entrar.');
 for(const c of active.values())c.abort();
 const prefix='radioapp.'+owner+'.';
 SN.clearHistory(0);
 await clearGuest(owner,true);
 saved.clear();
 try{
  for(const name of Object.keys(sessionStorage))if(name.startsWith(prefix))sessionStorage.removeItem(name);
  if(account?.legacy_owner)for(const k of ['volume','station','podcast-rate','podcast-mode'])localStorage.removeItem('radioapp.'+k);
  localStorage.removeItem('radioapp.policy.'+base.pathname);
 }catch{}
}
ready=existing().catch(()=>{});
window.RadioDownloads={ready,clearLocal,download,remove,audioUrl,get active(){return !closed;},fields:id=>offlineAllowed(saved.get(id)) ? saved.get(id).proof || {} : {},has:id=>offlineAllowed(saved.get(id)),busy:id=>active.has(id),
    unavailable:()=>[...saved.values()].filter(item=>!offlineAllowed(item)).map(item=>item.episode),
    episodes:()=>[...saved.values()].filter(offlineAllowed).sort((a,b)=>b.at-a.at).map(item=>item.episode)};
if (offline) {
    const list=byId('offline-episodes'), audio=byId('offline-audio'), status=byId('offline-status');
    let url,playVersion=0;
    async function play(ep){
        const version=++playVersion;
        try {
            const next=await audioUrl(ep.id);
            if (!next) throw new Error('No se encuentra el audio en este dispositivo.');
            if (version!==playVersion) {URL.revokeObjectURL(next);return;}
            audio.pause();if(url)URL.revokeObjectURL(url);url=next;
            audio.src=url;audio.hidden=false;status.textContent=ep.title;await audio.play();
        } catch(e){if(version===playVersion) status.textContent=e.message;}
    }
    function draw(){
        list.replaceChildren();
        const episodes=window.RadioDownloads.episodes();
        if (!episodes.length) status.textContent=owner?'Todavía no hay episodios descargados en este dispositivo.':'Entra en Sintonauta con conexión para acceder a tus descargas.';
        if (!episodes.length && window.RadioDownloads.unavailable().length) status.textContent='Hay descargas no disponibles por las restricciones de la fuente.';
        for(const ep of episodes){
            const row=document.createElement('button');row.className='offline-row';row.type='button';
            const name=document.createElement('strong');name.textContent=ep.displayTitle || ep.title;
            const program=document.createElement('small');program.textContent=ep.show.name;
            row.append(name,program);row.onclick=()=>play(ep);list.append(row);
        }
    }
    ready.then(draw);document.addEventListener('radio-download-change',draw);
}
})();
