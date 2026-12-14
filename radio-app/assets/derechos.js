(()=>{
'use strict';
const by=id=>document.getElementById(id);
const dlg=by('sn-legal'),select=by('sn-doc'),out=by('sn-export');
function open(i){
 select.value=i;
 dlg.querySelectorAll('article').forEach((a,n)=>a.hidden=n!==Number(i));
 if(!dlg.open)dlg.showModal();
 dlg.scrollTop=0;select.focus({preventScroll:true});
}
document.querySelectorAll('[data-legal]').forEach(el=>el.onclick=()=>open(el.dataset.legal));
select.onchange=()=>open(select.value);
by('sn-close').onclick=()=>dlg.close();
if(!out)return;
if(by('sn-update'))by('sn-update').onclick=()=>{
 by('account-tab').click();document.querySelector('[data-sn=accept]').scrollIntoView({block:'center'});
};
const text=out.querySelector('textarea');
function hide(){out.hidden=true;text.value='';}
by('sn-hide').onclick=hide;
addEventListener('pagehide',hide);
out.closest('details').addEventListener('toggle',e=>{if(!e.target.open)hide()});
by('sn-download').onclick=()=>{
 if(window.SintonautaPort){window.SintonautaPort.postMessage('datos:'+text.value);return;}
 const link=document.createElement('a');
 link.download='Sintonauta-datos.json';link.href=URL.createObjectURL(new Blob([text.value],{type:'application/json'}));
 link.click();setTimeout(()=>URL.revokeObjectURL(link.href),30000);
};
for(const form of document.querySelectorAll('form[data-sn]')){
 form.onsubmit=async ev=>{
  ev.preventDefault();
  if(form.dataset.confirm&&!confirm(form.dataset.confirm))return;
  const btn=form.querySelector('button:not([type=button])'),msg=form.querySelector('output');
  const body=new URLSearchParams(new FormData(form));body.set('csrf',by('account-panel').dataset.csrf);
  const a=form.dataset.sn;
  btn.disabled=true;msg.textContent='Procesando…';
  try{
   const r=await fetch('index.php?account=sn_'+a,{method:'POST',body,cache:'no-store'});
   const result=await r.json();
   if(!r.ok)throw Error(result.error||'No se guardó el cambio.');
   msg.textContent=result.message||'Listo.';
   if(result.export){
    text.value=JSON.stringify(result.export,null,2);out.hidden=false;text.focus();return;
   }
   if(a==='mail')return;
   if(a==='local'){
    window.snClearing=true;
    await RadioDownloads.clearLocal();
    by('logout-form').requestSubmit();return;
   }
   if(a==='history'||result.exit){
    window.snClearing=true;
    document.dispatchEvent(new Event('sintonauta-invalidate'));by('audio')?.pause();
    if(result.exit){location.replace('./');return;}
    SN.clearHistory(0);
   }
   location.reload();
  }catch(e){msg.textContent=e.message||'No se pudo completar la operación.';}
  finally{btn.disabled=false;const pass=form.querySelector('[name=confirm_password]');if(pass)pass.value='';}
 };
}
})();
