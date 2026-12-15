(() => {
'use strict';
const key='sintonauta.apk-intent.'+new URL('./',location.href).pathname;
const button=document.getElementById('sn-login-apk');
try{if(new URLSearchParams(location.search).get('apk_actualizar')==='1')sessionStorage.setItem(key,'1');}catch{}
if(button&&!button.disabled){try{if(sessionStorage.getItem(key)==='1'){const status=document.getElementById('sn-apk-feedback');if(status)status.textContent='Inicia sesión para descargar la nueva APK de Android.';}}catch{}}
if(button&&!button.disabled){button.addEventListener('click',()=>{
 try{sessionStorage.setItem(key,'1');}catch{}
 const status=document.getElementById('sn-apk-feedback');
 if(status)status.textContent='Entra con tu cuenta. Encontrarás la descarga de Android al abrir Inicio.';
 document.getElementById('email')?.focus();
});}
const ready=document.getElementById('sn-apk-ready');
if(ready){try{if(sessionStorage.getItem(key)==='1'){ready.hidden=false;sessionStorage.removeItem(key);}}catch{}
 document.getElementById('sn-apk-dismiss')?.addEventListener('click',()=>{ready.hidden=true;});}
})();
(() => {
'use strict';
const banner=document.getElementById('sn-android-update');
const client=window.SnAndroidClient;
// Old APKs expose the existing native bridge but not their exact version.
const native=!!client || !!window.SintonautaRadioNativa || !!window.SintonautaTransporteNativo;
if(!banner || !native || client?.test===true)return;
const installed=Number.isSafeInteger(client?.code)&&client.code>0?client.code:5;
let dismissed=null,checking=false,last=0;
function adopt(data){
 if(!data || data.available!==true || !Number.isSafeInteger(data.code)||data.code<=installed || typeof data.version!=='string'||!/^\d{1,6}\.\d{1,6}\.\d{1,6}$/.test(data.version)){
  banner.hidden=true;return;
 }
 banner.dataset.code=String(data.code);
 document.getElementById('sn-android-update-version').textContent='· v'+data.version;
 document.getElementById('sn-android-update-detail').textContent=client?.version?'Instalada: '+client.version+'. Hay una versión más reciente.':'Tu reproductor Android es de una versión anterior. Hay una actualización disponible.';
 banner.hidden=dismissed===data.code;
}
async function check(){
 if(checking || document.hidden || Date.now()-last<1500)return;
 checking=true;last=Date.now();
 try{
  const response=await fetch('actualizar-android.php?info=1',{cache:'no-store',credentials:'omit',redirect:'error'});
  if(!response.ok)throw Error('APK info unavailable');
  adopt(await response.json());
 }catch{banner.hidden=true;}
 finally{checking=false;}
}
document.getElementById('sn-android-later')?.addEventListener('click',()=>{dismissed=Number(banner.dataset.code);banner.hidden=true;});
document.addEventListener('visibilitychange',()=>{if(!document.hidden)check();});
document.addEventListener('sn-android-enter',check);
window.addEventListener('pageshow',check);
window.addEventListener('online',check);
check();
})();
