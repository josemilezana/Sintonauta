(() => {
'use strict';
const $=id=>document.getElementById(id);
const dialog=$('rp-ivoox'), panel=$('account-panel');
const account=JSON.parse($('account-data').textContent);
let channel=null;
try {if('BroadcastChannel' in window)channel=new BroadcastChannel('radipodcast-privacy-'+account.id)} catch {}
let choice=dialog.dataset.choice, notice=dialog.dataset.notice, pending=null, saving=false, revision=0;
const allowed=()=>choice==='allow';
const {host,related}=RPSource;
function blocked(show,ep){return !allowed() && related(show,ep)}
const jobs=new WeakMap();
let external=SN.external;
const fallback='assets/icon-192.png';
const observe='IntersectionObserver' in window?new IntersectionObserver(es=>{
 for(const en of es)if(en.isIntersecting){
  observe.unobserve(en.target);const job=jobs.get(en.target);if(job)render(en.target,job);
 }
},{rootMargin:'90px'}):null;
function dispose(img){
 observe?.unobserve(img);
 const old=jobs.get(img);
 if(old?.podcast)img.onerror=null;
 old?.controller?.abort();
 if(old?.blob)URL.revokeObjectURL(old.blob);
 jobs.delete(img);
}
// Let the browser display podcast images as images, including artwork on CDNs without CORS.
// Use the original source list on every redraw so restoring permission also restores the cover.
function podcastArt(img,job){
 job.podcast=true;
 const {show,ep,url}=job;
 const sources=[ep?.photo,ep?.image,...(ep?.imageAlternates||[]),url,show?.logo,...(show?.coverAlternates||[])];
 const seen=new Set();
 const denied=blocked(show,ep);
 const candidates=[];
 let reason='El editor no ha publicado una carátula disponible.';
 for(let value of sources){
  if(typeof value!=='string'||!value||value===fallback)continue;
  value=value.trim().replace(/^http:\/\//i,'https://').replace(/^\/\//,'https://');
  if(seen.has(value))continue;
  seen.add(value);
  if(!SN.art(value,show,ep))continue;
  if(denied||(host(value)&&!allowed())){
   reason='La conexión con iVoox está desactivada.';continue;
  }
  if(/^assets\/(logos|podcasts)\//.test(value)){
   if(/^[a-z0-9-]+$/.test(show?.id||''))candidates.push('caratula.php?id=pod-'+show.id);
  }else if(!external){
   reason='Las imágenes externas están desactivadas.';
  }else if(/^https:\/\//i.test(value))candidates.push(value);
 }
 let pos=0;
 function next(){
  if(jobs.get(img)!==job)return;
  if(pos<candidates.length){
   img.hidden=false;
   img.removeAttribute('title');
   img.onerror=next;
   img.src=candidates[pos++];
   return;
  }
  img.onerror=null;
  img.title=pos?'No se ha podido cargar la carátula del editor.':reason;
  img.src=fallback;
 }
 next();
}
function artwork(img,url,show,ep){
 if(typeof url==='string')url=url.replace(/^http:\/\//i,'https://');
 dispose(img);
 img.referrerPolicy='no-referrer';
 const job={url,show,ep};
 jobs.set(img,job);img.dataset.snArt='1';
 if(ep||show?.feed||show?.entry||show?.provider==='podcastindex'||img.classList.contains('station-logo')&&show)return podcastArt(img,job);
 if(img.loading==='lazy'&&observe&&url?.startsWith('https://'))observe.observe(img);
 else render(img,job);
}
async function render(img,job){
 const {url,show,ep}=job;
 const failed=()=>{
  if(jobs.get(img)!==job)return;
  if(img.classList.contains('station-image')){img.hidden=true;img.removeAttribute('src');}
  else if(img.closest('.directory-thumb')||img.closest('.episode-thumb'))img.hidden=true;
  else img.src=fallback;
 };
 img.hidden=false;
 if(!SN.art(url,show,ep))return failed();
 if((host(url)||related(show,ep))&&!allowed())return failed();
 if(url.startsWith('caratula.php?id=')){img.src=url;return;}
 if(/^assets\/(logos|podcasts)\//.test(url)){
  if(!show?.id||!/^[a-z0-9-]+$/.test(show.id))return failed();
  img.src='caratula.php?id=pod-'+show.id;return;
 }
 if(!external)return failed();
 const controller=job.controller=new AbortController();
 const timeout=setTimeout(()=>controller.abort(),9000);
 try{
  const res=await fetch(url,{mode:'cors',credentials:'omit',redirect:'error',referrerPolicy:'no-referrer',cache:'no-store',signal:controller.signal});
  const type=(res.headers.get('content-type')||'').split(';')[0].trim();
  const max=4194304;
  if(!res.ok||!res.body||!/^image\/(?:jpeg|png|gif|webp|avif|x-icon|vnd\.microsoft\.icon)$/i.test(type)||Number(res.headers.get('content-length'))>max)throw Error();
  const reader=res.body.getReader(),parts=[];let size=0;
  for(;;){
   const {value,done}=await reader.read();if(done)break;
   size+=value.length;if(size>max)throw Error();
   parts.push(value);
  }
  if(jobs.get(img)!==job||!img.isConnected||!external||controller.signal.aborted)return;
  job.blob=URL.createObjectURL(new Blob(parts,{type}));img.src=job.blob;
 }catch{
  controller.abort();
  if(jobs.get(img)!==job)return;
  failed();
 }finally{clearTimeout(timeout);}
}
function redraw(){
 for(const img of document.querySelectorAll('img[data-sn-art]')){
  const job=jobs.get(img);if(!job)continue;
  img.removeAttribute('src');
  artwork(img,job.url,job.show,job.ep);
 }
}
new MutationObserver(entries=>{
 for(const rec of entries)for(const el of rec.removedNodes){
  if(el.nodeType!==1||el.isConnected)continue;
  if(el.matches('img[data-sn-art]'))dispose(el);
  el.querySelectorAll('img[data-sn-art]').forEach(img=>{if(!img.isConnected)dispose(img)});
 }
}).observe(document.body,{subtree:true,childList:true});
const option=$('sn-external-art');
option.checked=external;
option.onchange=async()=>{
 option.disabled=true;
 if(!option.checked){external=false;redraw();}
 try{
  const out=await post('art_choice',{enabled:option.checked?'1':'0'});
  external=out.enabled;redraw();$('sn-art-status').textContent='Preferencia guardada.';
 }catch{ $('sn-art-status').textContent='No se pudo guardar. Vuelve a intentarlo.'; }
 finally{option.checked=external;option.disabled=false;}
};


function status() {
    $('rp-status').textContent=allowed()?'iVoox · Conexión permitida':choice==='deny'?'iVoox · Conexión rechazada':'iVoox · Sin permiso todavía';
    $('rp-review').textContent=allowed()?'Retirar permiso de iVoox':'Revisar iVoox';
}
function update(value){
    const was=allowed();
    choice=value; dialog.dataset.choice=value; revision++; status();
    if(was===allowed())return;
    if(!allowed())document.dispatchEvent(new Event('rp-revoked'));
    redraw();
}
async function post(action,fields){
    const body=new URLSearchParams({...fields,csrf:panel.dataset.csrf});
    const res=await fetch('index.php?account='+action,{method:'POST',credentials:'same-origin',body,cache:'no-store'});
    const data=await res.json().catch(()=>({}));
    if(!res.ok) {
        if(res.status===401 || res.status===409 || action==='ivoox_state' && res.status===403)update('ask');
        throw new Error(data.error||'No se pudo guardar. Vuelve a intentarlo.');
    }
    return data;
}
function finish(result) {
    const work=pending; pending=null;
    if(dialog.open)dialog.close();
    if(work)work(result);
}
function review(){
    if(pending || saving)return Promise.resolve(false);
    $('rp-error').textContent='';
    dialog.showModal();dialog.scrollTop=0;
    return new Promise(resolve=>{pending=resolve});
}
function controls(busy){
    saving=busy;
    for(const name of ['rp-review','rp-yes','rp-no','rp-cancel'])$(name).disabled=busy;
}
async function decide(value){
    if(saving)return;
    controls(true);
    const feedback=dialog.open?$('rp-error'):$('rp-status');
    feedback.textContent='Guardando…';
    if(value==='deny'){
        update('deny');
        if(!dialog.open)feedback.textContent='Guardando…';
    }
    try{
        const data=await post('ivoox_choice',{choice:value,notice});
        if(data.choice!==value || data.notice!==notice)throw new Error('Recarga la página para revisar el permiso.');
        update(value);
        channel?.postMessage({action:'refresh'});
        finish(allowed());
    }catch(error){
        feedback.textContent='No se ha podido confirmar el cambio. '+error.message;
    }finally{controls(false)}
}
$('rp-no').onclick=()=>decide('deny');
$('rp-yes').onclick=()=>decide('allow');
$('rp-cancel').onclick=()=>finish(false);
dialog.addEventListener('cancel',e=>{e.preventDefault();if(!saving)finish(false)});
$('rp-review').onclick=()=>allowed()?decide('deny'):review();
async function refresh(){
    if(saving)return;
    const start=revision;
    try {
        const data=await post('ivoox_state',{});
        if(start!==revision || saving)return;
        if(data.notice!==notice || data.id!==account.id){
            update('ask'); finish(false);
            $('rp-status').textContent='El aviso o la sesión ha cambiado. Recarga la página.';
        } else if(data.choice!==choice) {
            update(data.choice);finish(false);
        }
    } catch { /* No se concede ningún permiso a partir de un fallo de red. */ }
}
if(channel)channel.onmessage=refresh;
document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh()});
window.addEventListener('pageshow',e=>{if(e.persisted)refresh()});
status();
window.RPPrivacy=Object.freeze({allowed,blocked,related,host,artwork,review});
})();
