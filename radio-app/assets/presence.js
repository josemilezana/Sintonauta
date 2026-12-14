(() => {
'use strict';
const byId = id => document.getElementById(id);
const audio = byId('audio'), count = byId('presence-count'), capacity = byId('capacity');
let last = 0, pending = false, redirecting = false;
async function update(force = false, limit = null) {
    if (redirecting || (!force && (pending || Date.now()-last < 55000 || (document.hidden && audio.paused && !window.SintonautaLive)))) return;
    if (limit === null) pending = true;
    last = Date.now();
    const body = new URLSearchParams({csrf:byId('directory-dialog').dataset.csrf});
    if (limit !== null) body.set('limit',limit);
    try {
        const response = await fetch('index.php?presence=1',{method:'POST',body,cache:'no-store'});
        const data = await response.json();
        if (response.status === 401 || response.status === 429) {
            redirecting=true; document.dispatchEvent(new Event("sintonauta-invalidate")); audio.pause(); location.replace('./'); return;
        }
        if (!response.ok) throw new Error(data.error || 'No se pudo consultar el aforo.');
        if(data.policy!==SN.changed || data.cleared!==SN.cleared || data.notice!==byId('rp-ivoox')?.dataset.notice || data.ivoox!==byId('rp-ivoox')?.dataset.choice){
            window.snClearing=data.cleared!==SN.cleared;
            if(window.snClearing)SN.clearHistory(data.cleared);
            document.dispatchEvent(new Event('rp-revoked'));audio.pause();location.reload();return;
        }
        document.dispatchEvent(new Event('radio-presence-confirmed'));
        if (count) count.textContent = data.total + ' de ' + data.limit + ' plazas · ' + data.members + ' con cuenta';
        if (capacity && (limit !== null || !capacity.dataset.edited)) capacity.value = data.limit;
        if (limit !== null) { delete capacity.dataset.edited; byId('presence-feedback').textContent = 'Aforo actualizado.'; }
    } catch (error) {
        if (limit !== null) byId('presence-feedback').textContent=error.message;
        else if (count) count.textContent='No se pudo actualizar el recuento.';
    } finally { if (limit === null) pending=false; }
}
const refresh = () => update();
setInterval(refresh,30000);
window.addEventListener('pageshow',refresh);
document.addEventListener('visibilitychange',refresh);
audio.addEventListener('playing',refresh);
audio.addEventListener('timeupdate',refresh);
document.addEventListener('radio-section-change',({detail})=>{
    if (detail.section==='account' && detail.previous!=='account') update(true);
});
capacity?.addEventListener('input',()=>{capacity.dataset.edited='1'});
byId('capacity-form')?.addEventListener('submit',async event=>{
    event.preventDefault();
    const button=event.target.querySelector('button');
    button.disabled=true;
    try { await update(true,capacity.value); } finally { button.disabled=false; }
});
})();
