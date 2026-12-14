(() => {
    'use strict';
    let deferred = null;
    const standalone = matchMedia('(display-mode: standalone)');
    const inApp = () => !!window.SintonautaPort || standalone.matches || navigator.standalone === true ||
        document.referrer.startsWith('android-app://');
    let installed = false;
    const link = document.getElementById('open-install');
    const options = document.getElementById('install-options');
    const dialog = document.getElementById('install-dialog');
    const ready = dialog && typeof dialog.showModal === 'function';
    const promptButton = document.getElementById('install-now');
    const status = document.getElementById('install-status');
    if (!link || !dialog || !promptButton) return;

    // Activar la caché al pedir la instalación, no al entrar en el acceso.
    link.addEventListener('click',()=>{
        if(window.isSecureContext && 'serviceWorker' in navigator)
            navigator.serviceWorker.register('downloads-worker.js').catch(()=>{});
    },{once:true});
    function sync() {
        options.hidden = installed || inApp();
        promptButton.hidden = !deferred || options.hidden;
        if (options.hidden && dialog.open) dialog.close();
    }
    function message(text) {
        status.textContent = text;
        status.hidden = !text;
    }
    sync();
    standalone.addEventListener?.('change', sync);
    window.addEventListener('appinstalled', () => {
        deferred = null;
        installed = true;
        sync();
    });
    if (!ready) return; // El enlace normal lleva a las instrucciones completas.
    link.setAttribute('aria-haspopup','dialog');
    link.setAttribute('aria-controls',dialog.id);
    window.addEventListener('beforeinstallprompt', event => {
        if (installed || inApp() || typeof event.prompt !== 'function') return;
        event.preventDefault();
        deferred = event;
        message('');
        sync();
    });
    const ua = navigator.userAgent;
    const ios = /iPad|iPhone|iPod/i.test(ua) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const system = ios ? 'ios' : /Android/i.test(ua) ? 'android' : 'pc';
    const browser = /SamsungBrowser/i.test(ua) ? 'samsung' :
        /Edg(?:A|iOS)?\//i.test(ua) ? 'edge' : /Firefox|FxiOS/i.test(ua) ? 'firefox' :
        /Safari/i.test(ua) && !/Chrome|Chromium|CriOS|Android/i.test(ua) ? 'safari' : 'chrome';
    const tabs = dialog.querySelector('.install-os');
    const devices = [...tabs.querySelectorAll('button')];
    const groups = [...dialog.querySelectorAll('[data-system]')];
    function select(os) {
        devices.forEach(btn => btn.setAttribute('aria-pressed',String(btn.dataset.os === os)));
        groups.forEach(group => { group.hidden = group.dataset.system !== os; });
    }
    tabs.hidden = false;
    devices.forEach(btn => btn.addEventListener('click', () => select(btn.dataset.os)));
    for (const group of groups) {
        const choices = [...group.querySelectorAll('details')];
        const detected = choices.find(el => el.dataset.agent === browser) ||
            (group.dataset.system === 'ios' && ios && browser !== 'safari' ? choices[1] : choices[0]);
        for (const item of choices) {
            item.open = item === detected;
            item.addEventListener('toggle', () => {
                if (item.open) choices.forEach(other => { if (other !== item) other.open = false; });
            });
        }
    }
    select(system);
    if (!window.isSecureContext) message('Para instalar la web, ábrela con HTTPS. En una red local también puedes crear un acceso directo.');
    link.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button) return;
        event.preventDefault();
        dialog.showModal();
        dialog.scrollTop = 0;
    });
    dialog.querySelector('.install-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const area = dialog.getBoundingClientRect();
        if (event.clientX < area.left || event.clientX > area.right ||
            event.clientY < area.top || event.clientY > area.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => { if (!options.hidden) link.focus({preventScroll:true}); });
    promptButton.addEventListener('click', async () => {
        const event = deferred;
        if (!event) return;
        deferred = null;
        sync();
        try {
            const result = await event.prompt();
            const choice = result?.outcome ? result : await event.userChoice;
            if (installed) return;
            message(choice?.outcome === 'accepted' ? 'El navegador ha aceptado la instalación. Busca Sintonauta entre tus aplicaciones.' :
                'Puedes instalarla más tarde desde el menú del navegador.');
        } catch {
            message('Tu navegador no ha podido abrir el instalador. Sigue los pasos de abajo.');
        }
    });
})();
