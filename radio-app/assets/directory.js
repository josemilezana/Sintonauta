(() => {
'use strict';
const byId = id => document.getElementById(id);
const dialog = byId('directory-dialog');
const body = dialog.querySelector('.directory-body');
const query = byId('directory-query');
const kind = byId('directory-kind');
const communityNames = new Set(['radio vallekas', 'omc radio', 'cuac fm']);
kind.addEventListener('change', filterResults);
const results = byId('directory-results');
const retry = byId('directory-retry');
const more = byId('directory-more');
const status = byId('directory-status');
const feedback = byId('directory-feedback');
const savedList = byId('directory-saved-list');
const collator = new Intl.Collator('es', {sensitivity:'base',numeric:true,ignorePunctuation:true});
const byName = (a,b) => collator.compare(a.name,b.name) || collator.compare(a.region,b.region);
const batch = 48;
let catalog = [], matches = [], shown = 0, activeLoad = null, opener = null, dated = '';
let nextRefresh = 0, changing = false;

function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
}

function thumbnail(station) {
    const frame = element('span', '', 'directory-thumb');
    frame.setAttribute('aria-hidden', 'true');
    const words = station.name.match(/[\p{L}\p{N}]+/gu) || [];
    frame.textContent = words.slice(0,2).map(word => Array.from(word)[0]).join('').toLocaleUpperCase('es') || 'FM';
    const sources = [...new Set([station.logo, station.siteIcon].filter(Boolean))];
    if (sources.length) {
        const img = element('img');
        img.alt = '';
        img.width = img.height = 42;
        img.loading = 'lazy';
        img.decoding = 'async';
        img.referrerPolicy = 'no-referrer';
        let source = 0;
        if(!station.feed&&!station.entry)img.addEventListener('error', () => {
            source++;
            if (source < sources.length) RPPrivacy.artwork(img,sources[source],station);
            else img.remove();
        });
        RPPrivacy.artwork(img,sources[source],station);
        frame.append(img);
    }
    return frame;
}

function entry(station, details) {
    const li = element('li', '', 'directory-entry');
    const line = element('div');
    line.append(element('strong', station.name), element('small', details.filter(Boolean).join(' · ')));
    li.append(thumbnail(station), line);
    return li;
}

window.RadioDirectoryUI = {entry};

function renderSaved() {
    const saved = RadioDial.saved();
    byId('directory-saved').hidden = !saved.length;
    byId('directory-saved-count').textContent = '(' + saved.length + ')';
    const fragment = document.createDocumentFragment();
    for (const station of saved) {
        const li = entry(station, [station.category, station.region]);
        const remove = element('button', 'Quitar', 'quiet');
        remove.type = 'button';
        remove.dataset.id = station.id;
        remove.setAttribute('aria-label', 'Quitar ' + station.name + ' del dial');
        li.append(remove);
        fragment.append(li);
    }
    savedList.replaceChildren(fragment);
}

function resultAction(button, item) {
    const existing = item.savedId || (RadioDial.has(item.id) ? item.id : '');
    button.dataset.saved = existing;
    button.classList.toggle('add-station', !existing);
    button.textContent = existing ? 'Ver en mi dial' : 'Añadir';
    button.setAttribute('aria-label', (existing ? 'Ver en mi dial' : 'Añadir al dial') + ' · ' + item.name);
    button.disabled = changing || RadioDial.busy;
}

function appendResults() {
    const fragment = document.createDocumentFragment();
    const end = Math.min(shown + batch, matches.length);
    for (; shown < end; shown++) {
        const item = matches[shown];
        const li = entry(item, [item.region, item.tag, item.quality, item.httpOnly ? 'Solo HTTP' : '']);
        const button = element('button', '', 'quiet');
        button.type = 'button';
        button.dataset.index = String(shown);
        resultAction(button, item);
        li.append(button);
        fragment.append(li);
    }
    results.append(fragment);
    more.hidden = shown >= matches.length;
}

function filterResults() {
    if (activeLoad) return;
    const needle = RadioFilters.normalize(query.value);
    const words = needle.split(/\s+/).filter(Boolean);
    const candidates = kind.value === 'all' ? catalog : catalog.filter(item =>
        item.community === (kind.value === 'community'));
    if (!words.length) matches = candidates;
    else {
        // Prefer exact station names, then prefixes. Use Spanish collation for ties.
        const exact = [], prefix = [], other = [];
        for (const item of candidates) {
            if (!words.every(word => item.searchText.includes(word))) continue;
            if (item.searchName === needle) exact.push(item);
            else if (item.searchName.startsWith(needle)) prefix.push(item);
            else other.push(item);
        }
        matches = [...exact.sort(byName), ...prefix.sort(byName), ...other.sort(byName)];
    }
    shown = 0;
    results.replaceChildren();
    body.scrollTop = 0;
    appendResults();
    const total = matches.length.toLocaleString('es-ES');
    status.textContent = (matches.length ? total + (matches.length === 1 ? ' señal' : ' señales')
        : 'No hay coincidencias. Prueba con otro nombre, zona o estilo.') + dated;
}

async function refreshIfNeeded() {
    if (Date.now() < nextRefresh) return;
    nextRefresh = Date.now() + 300000;
    try {
        const refreshed = await RadioDial.request('index.php?directory=refresh');
        if (refreshed.fresh && dialog.open && !changing && !matches.length && !activeLoad) loadCatalog();
    } catch { /* The saved catalog is already usable. */ }
}

async function loadCatalog() {
    activeLoad?.abort();
    const task = new AbortController();
    activeLoad = task;
    retry.hidden = true;
    more.hidden = true;
    status.textContent = 'Cargando emisoras…';
    try {
        const data = await RadioDial.request('index.php?directory=search&all=1', {signal:task.signal});
        if (task !== activeLoad) return;
        catalog = data.items;
        for (const item of catalog) {
            item.searchName = RadioFilters.normalize(item.name);
            item.community = communityNames.has(item.searchName) ||
                /(?:^|[^a-z])(?:radio libre|radio comunitaria|radio colaborativa|community radio)(?:$|[^a-z])/.test(RadioFilters.normalize([item.tag, item.aliases].join(' ')));
            item.searchText = RadioFilters.normalize([item.name, item.region, item.tag, item.aliases].join(' '));
        }
        // Put available additions first. Keep the directory's original order within each group.
        catalog.sort((a,b) => Number(Boolean(a.savedId)) - Number(Boolean(b.savedId)));
        dated = data.dated ? ' · Copia del ' + data.date : '';
        activeLoad = null;
        filterResults();
        if (data.dated) refreshIfNeeded();
    } catch (err) {
        if (task !== activeLoad) return;
        activeLoad = null;
        status.textContent = err.message;
        retry.hidden = false;
    }
}

function openDirectory(event) {
    opener = event.currentTarget;
    kind.value = 'all';
    query.value = opener.id === 'directory-from-empty' && byId('station-list').childElementCount ? byId('station-search').value.trim() : '';
    const filter = document.querySelector('.categories [aria-pressed="true"]')?.dataset.category;
    if (filter && filter !== 'Todas') byId('directory-category').value = filter;
    catalog = [];
    matches = [];
    shown = 0;
    results.replaceChildren();
    feedback.textContent = '';
    byId('directory-saved').open = false;
    renderSaved();
    dialog.showModal();
    body.scrollTop = 0;
    (query.value ? query : byId('directory-title')).focus({preventScroll:true});
    loadCatalog();
}

function reveal(id) {
    dialog.close();
    RadioDial.reveal(id);
}

async function act(button, action, item) {
    if (changing || RadioDial.busy) return;
    if (action === 'remove' && !window.confirm('¿Quitar «' + item.name + '» de tu dial?')) return;
    changing = true;
    feedback.textContent = '';
    for (const b of dialog.querySelectorAll('li button')) b.disabled = true;
    try {
        if (action === 'reveal') {
            const id = button.dataset.saved;
            if (!RadioDial.has(id)) await RadioDial.request('index.php?directory=state');
            if (RadioDial.has(id)) {reveal(id);return}
            item.savedId = null;
            feedback.textContent = 'Puedes volver a añadir esta emisora.';
            return;
        }
        button.textContent = action === 'add' ? 'Añadiendo…' : 'Quitando…';
        const data = await RadioDial.edit(action, {id:item.id, category:byId('directory-category').value});
        for (const row of catalog) {
            if (action === 'remove' && row.savedId === item.id) row.savedId = null;
            if (action === 'add' && row.id === item.id) row.savedId = data.selected;
        }
        renderSaved();
        feedback.textContent = action === 'remove' ? 'Has quitado «' + item.name + '» del dial.'
            : (data.changed ? 'Has añadido «' + item.name + '» a tu dial.' : '«' + item.name + '» ya estaba en tu dial.');
        if (action === 'remove' && dialog.open) {
            (byId('directory-saved').hidden ? query : byId('directory-saved').querySelector('summary')).focus();
        }
    } catch (err) {
        feedback.textContent = err.message;
    } finally {
        changing = false;
        for (const b of savedList.querySelectorAll('button')) {b.disabled = false; b.textContent = 'Quitar'}
        for (const b of results.querySelectorAll('button')) resultAction(b, matches[Number(b.dataset.index)]);
    }
}

byId('directory-open').addEventListener('click', openDirectory);
byId('directory-from-empty').addEventListener('click', openDirectory);
byId('directory-close').addEventListener('click', () => dialog.close());
dialog.addEventListener('close', () => {
    if (dialog.open) return;
    activeLoad?.abort();
    activeLoad = null;
    if (document.activeElement === document.body && opener && !opener.closest('[hidden]')) opener.focus();
});
query.addEventListener('input', () => {feedback.textContent=''; if(retry.hidden) filterResults()});
byId('directory-form').addEventListener('submit', event => {event.preventDefault(); if(retry.hidden) filterResults(); else loadCatalog()});
retry.addEventListener('click', loadCatalog);
more.addEventListener('click', appendResults);
// The full filtered catalog is in memory. Extend the list without another request.
body.addEventListener('scroll', () => {
    if (dialog.open && !more.hidden && body.scrollHeight - body.scrollTop - body.clientHeight < 240) appendResults();
}, {passive:true});
results.addEventListener('click', event => {
    const button = event.target.closest('button[data-index]');
    const item = button && matches[Number(button.dataset.index)];
    if (item) act(button, button.dataset.saved ? 'reveal' : 'add', item);
});
savedList.addEventListener('click', event => {
    const button = event.target.closest('button[data-id]');
    const station = button && RadioDial.saved().find(s => s.id === button.dataset.id);
    if (station) act(button, 'remove', station);
});
})();
