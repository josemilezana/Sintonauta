(() => {
'use strict';
const data=id=>JSON.parse(document.getElementById(id)?.textContent||'null');
const path=new URL('./',location.href).pathname,key='radioapp.policy.'+path;
const account=data('account-data');
let state=data('sn-policy');
try {
 if(state&&localStorage.getItem(key))localStorage.setItem(key,JSON.stringify(state));
 else if(document.getElementById('offline-episodes'))state=JSON.parse(localStorage.getItem(key));
} catch {}
const is=(type,...values)=>(state?.rules||[]).some(([t,v])=>t===type&&values.some(x=>x&&(x===v||String(x).split(/[?#]/)[0]===v||(!String(x).includes('://')&&String(x).toLowerCase()===v.toLowerCase()))));
const host=url=>{try{return new URL(url).hostname.toLowerCase().replace(/\.+$/,'')}catch{return ''}};
function domain(url,type='dominio'){
 const h=host(url);
 return !!h&&(state?.rules||[]).some(([t,v])=>type===t&&(v===h||(!['descarga','arte'].includes(t)&&h.endsWith('.'+v))));
}
function banned(show,ep){
 const p=show||ep?.show||{};
 return !state||is('proveedor',p.provider,p.meta?.host,window.RPSource?.related(p,ep)?'ivoox':'')||
 is('feed',p.feed)||is('podcast',p.id,p.web,p.name)||is('solo-web',p.id)||
 is('episodio',ep?.id,ep?.url,ep?.web,ep?.title,ep?.sourceAudioUrl,ep?.sourceAudioTarget)||[p.feed,p.web,ep?.url,ep?.web,ep?.sourceAudioUrl,ep?.sourceAudioTarget].some(u=>domain(u));
}
function download(p,ep){
 return !banned(p,ep)&&!ep?.restricted&&!ep?.sourceAudioUrl&&/^https:\/\//i.test(ep?.url)&&domain(ep.url,'descarga')&&!domain(ep.url,'sin-descarga')&&!window.RPSource?.related(p,ep);
}
function art(u,p,ep){
 if(!u||!state||is('imagen',u)||banned(p,ep))return false;
 if(ep?.restricted&&!ep.publicArt&&u!==p?.logo&&!(p?.coverAlternates||[]).includes(u))return false;
 if(/^caratula\.php\?id=radio-[a-z0-9-]+$/.test(u))return true;
 if(/^assets\/(logos|podcasts)\/[a-z0-9-]+\.(png|svg|jpg)$/.test(u))return !is('imagen','pod-'+p?.id);
 try{
  const x=new URL(u),h=x.hostname.toLowerCase().replace(/\.+$/,'');
  if(x.protocol!=='https:'||x.username||x.password||x.port||!h.includes('.')||/^[\d.]+$/.test(h)||/\.(local|internal|localhost|home|lan|test|invalid)$/.test(h)||domain(u))return false;
  return !is('proveedor',h)&&(!window.RPSource?.host(u)||!is('proveedor','ivoox'));
 }catch{return false;}
}
function clearHistory(stamp){
 if(!account)return;
 const prefix='radioapp.'+account.id+'.';
 try{
  for(const k of Object.keys(localStorage))for(const base of account.legacy_owner?[prefix,'radioapp.']:[prefix]){
   if(k===base+'listening-point'||k.startsWith(base+'progress.'))localStorage.removeItem(k);
  }
  localStorage.setItem(prefix+'cleared',String(stamp));
 }catch{}
}
try{if(account&&state?.cleared>Number(localStorage.getItem('radioapp.'+account.id+'.cleared')))clearHistory(state.cleared)}catch{}
window.SN=Object.freeze({external:state?.external!==false,remember(){if(state)try{localStorage.setItem(key,JSON.stringify(state));}catch{}},banned,art,download,domain,clearHistory,changed:state?.changed,cleared:state?.cleared});
})();
