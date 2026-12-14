(() => {
'use strict';
const panel=document.getElementById('account-panel');
if(!panel) return;
const $=id=>document.getElementById(id), feedback=$('account-feedback');
let busy=false;
function message(text,error=false){feedback.textContent=text;feedback.classList.toggle('error',error);feedback.setAttribute('role',error?'alert':'status')}
async function request(action, fields){
 const options={credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}};
 if(fields){const body=new URLSearchParams(fields);body.set('csrf',panel.dataset.csrf);options.method='POST';options.body=body}
 const res=await fetch('index.php?account='+encodeURIComponent(action),options);
 let data;try{data=await res.json()}catch{throw new Error('No se pudo leer la respuesta. Recarga la página.')}
 if(!res.ok)throw new Error(data.error || 'No se pudo completar la operación.');
 if(data.csrf){
  panel.dataset.csrf=data.csrf;document.getElementById('directory-dialog').dataset.csrf=data.csrf;
  document.querySelectorAll('input[name="csrf"]').forEach(input=>input.value=data.csrf);
 }
 return data;
}
function button(text,fn){const b=document.createElement('button');b.type='button';b.className='quiet';b.textContent=text;b.addEventListener('click',fn);return b}
function row(title,note,action){const li=document.createElement('li'),text=document.createElement('div'),strong=document.createElement('strong'),small=document.createElement('small');strong.textContent=title;small.textContent=note;text.append(strong,small);li.append(text);if(action)li.append(action);return li}
function render(data){
 $('account-identity').textContent=data.user.role==='guest'?'Sesión de invitado':data.user.name+' · '+data.user.email;
 if(!data.mail)return;
 const m=data.mail;
 for(const [id,key] of Object.entries({'mail-host':'smtp_host','mail-port':'smtp_port','mail-security':'smtp_security','mail-user':'smtp_user','mail-from':'smtp_from'})){
  $(id).value=m[key] ?? (id==='mail-port'?'465':(id==='mail-security'?'ssl':''));
 }
 $('mail-password').value='';$('mail-password').required=!m.configured;
 $('mail-needed').hidden=!!m.configured;
 $('invite-submit').disabled=!m.configured;
 $('mail-test').disabled=!m.configured;
 const users=$('account-users');users.replaceChildren();
 data.users.forEach(u=>{
  const control=u.role==='admin'?null:button(u.active?'Desactivar':'Activar',()=>{
   if(u.active && !confirm('¿Desactivar el acceso de '+u.name+'? Sus emisoras se conservarán.'))return;
   run(async()=>{const confirm_password=$('sn-manage').value;$('sn-manage').value='';
   if(!confirm_password){$('sn-manage').focus();throw new Error('Introduce tu contraseña para cambiar el acceso.');}
   const out=await request('active',{id:u.id,active:u.active?'0':'1',confirm_password});await refresh();message(out.message)});
  });
  users.append(row(u.name,u.email+' · '+(u.role==='admin'?'Administrador':(u.active?'Activo':'Desactivado')),control));
 });
 const invites=$('account-invites');invites.replaceChildren();
 if(!data.invites.length)invites.append(row('Todavía no has creado invitaciones',''));
 data.invites.forEach(inv=>{
  const pending=!inv.used&&!inv.revoked&&inv.expires*1000>Date.now();
  const state=inv.used?'Utilizada':inv.revoked?'Cancelada':pending?'Pendiente':'Caducada';
  const action=pending?button('Cancelar',()=>run(async()=>{const out=await request('revoke',{id:inv.id});await refresh();message(out.message)})):null;
  invites.append(row(inv.email||'WhatsApp / enlace',state+' · '+new Date(inv.created*1000).toLocaleDateString('es-ES'),action));
 });
}
async function refresh(){render(await request('me'))}
async function run(fn){
 if(busy)return;busy=true;panel.setAttribute('aria-busy','true');message('Un momento…');
 try{await fn()}catch(err){message(err.message || 'No se pudo conectar.',true)}
 finally{busy=false;panel.removeAttribute('aria-busy')}
}
document.addEventListener('radio-section-change',({detail})=>{
 if(detail.section==='account' && detail.previous!=='account') run(async()=>{await refresh();message('')});
});
$('password-form')?.addEventListener('submit',event=>{
 event.preventDefault();run(async()=>{const out=await request('password',new FormData(event.target));event.target.reset();message(out.message)})
});
if($('invite-form')){
 const mode=$('invite-mode');
 mode.addEventListener('change',()=>{const email=mode.value==='email';$('invite-email-field').hidden=!email;$('invite-email').required=email});
 $('invite-form').addEventListener('submit',event=>{
  event.preventDefault();run(async()=>{
   const out=await request('invite',new FormData(event.target));
   $('invite-link').value=out.url;
   $('invite-whatsapp').href='https://wa.me/?text='+encodeURIComponent('Te invito a Sintonauta. Crea tu cuenta y guarda tus emisoras:\n'+out.url+'\nEl enlace caduca en siete días.');
   $('invite-delivery').textContent=out.warning|| (out.mail_sent?'El servidor ha aceptado el correo de invitación.':'Abre WhatsApp, elige a quién invitar y envía el mensaje.');
   $('invite-result').hidden=false;
   await refresh();message(out.warning?'La invitación está creada, pero no se ha podido enviar el correo. Puedes copiar su enlace.':'Invitación creada.',!!out.warning);
   $('invite-result').scrollIntoView({block:'nearest'});
  });
 });
 $('invite-copy').addEventListener('click',async()=>{
  try{await navigator.clipboard.writeText($('invite-link').value);message('Enlace copiado.')}
  catch{$('invite-link').focus();$('invite-link').select();message('Selecciona y copia el enlace.')}
 });
 $('mail-form').addEventListener('submit',event=>{
  event.preventDefault();run(async()=>{const out=await request('mail_save',new FormData(event.target));event.target.elements.confirm_password.value='';await refresh();message(out.message)})
 });
 $('mail-test').addEventListener('click',()=>run(async()=>{const out=await request('mail_test',{});message(out.message)}));
}
})();
