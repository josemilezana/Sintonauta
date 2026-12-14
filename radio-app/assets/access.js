(() => {
'use strict';
document.querySelectorAll('.password-visibility').forEach(button => button.addEventListener('click', () => {
 const input = button.previousElementSibling;
 const show = input.type === 'password'; input.type = show ? 'text' : 'password';
 if (!button.querySelector('svg')) button.textContent = show ? 'Ocultar' : 'Ver';
 button.setAttribute('aria-pressed', String(show));
 button.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
}));
const form=document.getElementById('access-form');
form?.addEventListener('submit',()=>{
 const button=form.querySelector('button[type="submit"]');
 if(button){button.disabled=true;button.textContent='Un momento…';form.setAttribute('aria-busy','true')}
});
// Reload pages restored from the back/forward cache after a change of account.
window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
})();
