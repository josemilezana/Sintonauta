(() => {
'use strict';
const key='sintonauta.apk-intent.'+new URL('./',location.href).pathname;
const button=document.getElementById('sn-login-apk');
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
