(() => {
    'use strict';
    const nav = document.querySelector('.bottom-nav');
    const dock = document.getElementById('playback-dock');
    const buttons = new Map([...nav.querySelectorAll('button[data-section]')].map(button => [button.dataset.section, button]));
    const logout = document.getElementById('logout-form');
    const account = JSON.parse(document.getElementById('account-data').textContent);
    const key = 'radioapp.' + account.id + '.navigation.' + new URL('./', location.href).pathname;
    const start = performance.now();
    const clock = JSON.parse(document.getElementById('listening-data').textContent).clock;
    let updated = Number(nav.dataset.updated);
    let section = null;
    let pending = null;

    function measureDock() {
        document.documentElement.style.setProperty('--dock-height', dock.getBoundingClientRect().height + 'px');
    }
    if ('ResizeObserver' in window) {
        new ResizeObserver(measureDock).observe(dock);
    } else {
        window.addEventListener('resize', measureDock);
        document.addEventListener('radio-player-change', measureDock);
        document.getElementById('player-expand').addEventListener('click', measureDock);
    }
    measureDock();

    function savePending() {
        if (!pending) return;
        const change = pending;
        const body = new URLSearchParams({
            nav_section: change.section, nav_updated: String(change.updated), csrf: logout.elements.csrf.value
        });
        fetch('index.php?account=navigation', {method:'POST', body, keepalive:true})
            .then(response => {
                if (!response.ok || pending !== change) return;
                pending = null;
                try { sessionStorage.removeItem(key); } catch {}
            }).catch(() => { /* Se reintenta al recuperar la conexión o al recargar la página. */ });
    }
    function show(next, {openEpisode = false} = {}) {
        if (!buttons.has(next)) return;
        const previous = section;
        section = next;
        for (const [name, button] of buttons) {
            document.getElementById(button.getAttribute('aria-controls')).hidden = name !== next;
            if (name === next) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
        }
        if (previous !== null && previous !== next) {
            updated = Math.max(updated + 1, Math.floor(clock + performance.now() - start));
            pending = {section:next, updated};
            try { sessionStorage.setItem(key, JSON.stringify(pending)); } catch {}
            savePending();
        }
        logout.elements.nav_section.value = section;
        logout.elements.nav_updated.value = String(updated);
        document.dispatchEvent(new CustomEvent('radio-section-change', {detail:{section, previous, openEpisode}}));
        if (previous !== null && !openEpisode) window.scrollTo(0, 0);
    }

    let first = nav.querySelector('[aria-current="page"]').dataset.section;
    try {
        const local = JSON.parse(sessionStorage.getItem(key));
        if (local && buttons.has(local.section) && Number.isSafeInteger(local.updated) && local.updated > updated) {
            // Conserva el reloj, pero no restaura la pestaña anterior al cargar.
            updated = local.updated;
            sessionStorage.removeItem(key);
        }
    } catch {}
    nav.addEventListener('click', event => {
        const button = event.target.closest('button[data-section]');
        if (button) show(button.dataset.section);
    });
    window.RadioNavigation = {show};
    show(first);
    savePending();
    window.addEventListener('online', savePending);
})();
