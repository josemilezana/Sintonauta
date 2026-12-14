(() => {
    'use strict';
    if (window.SintonautaBack || window !== window.top) return;
    const native = !!window.SintonautaPort;
    const byId = id => document.getElementById(id);
    const visible = el => !!el && !el.closest('[hidden]') && el.getClientRects().length > 0;
    const current = () => document.querySelector('.bottom-nav [aria-current="page"]')?.dataset.section;
    const stack = [];
    let last = current(), armed = false;
    const dialogs = [];
    function topDialog() {
        const active = document.activeElement?.closest?.('dialog[open]');
        return active || dialogs.slice().reverse().find(d=>d.open) || [...document.querySelectorAll('dialog[open]')].pop();
    }
    function inner(dialog) {
        if (dialog.id === 'pod-picker' && visible(byId('pi-back'))) {
            byId('pi-back').click(); return true;
        }
        if (dialog.id === 'playlist-dialog') {
            const parent = [...dialog.querySelectorAll('button')].find(b=>b.textContent.trim()==='← Mis listas');
            if (visible(parent)) { parent.click(); return true; }
        }
        return false;
    }
    function back() {
        const dialog = topDialog();
        if (dialog) {
            if (!inner(dialog) && dialog.dispatchEvent(new Event('cancel',{cancelable:true})) && dialog.open) dialog.close();
            return true;
        }
        if (byId('player-expand')?.getAttribute('aria-expanded') === 'true') {
            byId('player-expand').click(); return true;
        }
        if (current() === 'podcasts' && visible(byId('podcast-back'))) {
            byId('podcast-back').click(); return true;
        }
        const previous = stack.pop();
        if (previous && window.RadioNavigation) {
            last = previous;
            window.RadioNavigation.show(previous);
            return true;
        }
        if (native && (location.search || /\/(avisos\.html|instalar\.php|descargas\.html)$/.test(location.pathname))) {
            location.replace('./');
            return true;
        }
        return false;
    }
    window.SintonautaBack = back;
    // Un único escalón de historial para las vistas internas, nunca una URL de autenticación.
    const needsBack = () => stack.length || (current() === 'podcasts' && visible(byId('podcast-back'))) ||
        byId('player-expand')?.getAttribute('aria-expanded') === 'true';
    function arm() {
        if (native || armed || !needsBack() || !byId('logout-form')) return;
        try {
            history.pushState({sintonautaView:true},'');
            armed = true;
        } catch {}
    }
    document.addEventListener('radio-section-change',({detail:{section,previous}})=>{
        if (previous && last !== section && previous !== section) {
            const i = stack.indexOf(section);
            if (i>=0) stack.length=i;
            else { stack.push(previous); if(stack.length>6)stack.shift(); }
        }
        last=section;
        arm();
    });
    document.addEventListener('cancel',e=>{
        if(e.target.tagName==='DIALOG' && inner(e.target)) e.preventDefault();
    },true);
    function wire() {
        last=current();
        const observer = new MutationObserver(list=>{
            for (const {target} of list) {
                if(target.tagName!=='DIALOG') continue;
                const index=dialogs.indexOf(target);
                if(index>=0)dialogs.splice(index,1);
                if(target.open)dialogs.push(target);
            }
            arm();
        });
        document.querySelectorAll('dialog,#episode-panel,#player-expand').forEach(el=>
            observer.observe(el,{attributes:true,attributeFilter:['open','hidden','aria-expanded']}));
        if (native) {
            const install=byId('install-options');
            if (install) install.hidden=true;
            const style=document.createElement('style');
            style.textContent='#install-options{display:none!important}';
            document.head.append(style);
        }
    }
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',wire,{once:true});
    else wire();
    if (!native) {
        window.addEventListener('popstate',e=>{
            if (e.state?.sintonautaView) { armed=true; return; }
            if (!armed) return;
            armed=false;
            back();
            arm();
        });
    }
})();
