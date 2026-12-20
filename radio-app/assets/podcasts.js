(() => {
'use strict';
const catalog=JSON.parse(document.getElementById('podcast-data').textContent);
const $=id=>document.getElementById(id);
let show=null, feed=null, limit=20, request=0, controller=null;
const node=(tag,text,cls)=>{const e=document.createElement(tag);if(text)e.textContent=text;if(cls)e.className=cls;return e};
document.addEventListener('radio-section-change',({detail})=>{
    updateShuffle();
    if (detail.section!=='podcasts') return;
    if (!detail.openEpisode && !$('episode-panel').hidden) closeEpisodes();
    if (detail.previous!=='podcasts') window.RadioPodcastLibrary?.visit([...selected]);
    requestAnimationFrame(nearEnd);
});
const collection = $('podcast-catalog');
const picker = $('pod-picker');
const pickerBody = picker.querySelector('.directory-body');
const list = $('pod-options');
const more = $('pod-more');
const batch = 48;
const programs = new Map(catalog.map(p => [p.id, p]));
let selected = JSON.parse($('pod-selection').textContent);
let saving = false;
let pageNumber = 0, cursors = [0], nextCursor = null, revision = '', retryDirectory;
let matches = [], shown = 0;
let searchTimer, indexRequest, searchVersion = 0;
const providerNames = {rtve:'RTVE Play', ivoox:'iVoox', podcastindex:'Podcast Index'};

const discovery=RadioDiscovery(()=>filterDirectory());
let restartOnOpen=false, detailShow=null, returnToDetail=false, pickerScroll=0, detailOpener=null;

function matching(podcast, query) {
    const provider = podcast.opmlImported ? (podcast.directory ? podcast.directory+' · '+podcast.meta.host : 'RSS importado') : (providerNames[podcast.provider] || '');
    const text = RadioFilters.normalize([podcast.name, podcast.description, provider].join(' '));
    return query.every(word => text.includes(word));
}

function words(value) {
    return RadioFilters.normalize(value).split(/\s+/).filter(Boolean);
}

function shortDescription(value, max) {
    const text = (value || '').normalize('NFC').replace(/\s+/gu, ' ').trim();
    const chars = Array.from(text);
    if (chars.length <= max) return {text, truncated:false};
    const suffix = ' (...)';
    const at = max - suffix.length;
    let start = chars.slice(0, at).join('');
    if (!/\s/u.test(chars[at])) start = start.replace(/\s+\S*$/u, '');
    return {text:start.trimEnd().replace(/[,;:]+$/u, '') + suffix, truncated:true};
}

function podcastCard(podcast) {
    const card = node('article', '', 'station');
    card.dataset.id = podcast.id;
    card.style.setProperty('--station', podcast.color);
    const play = node('button', '', 'station-play');
    play.type = 'button';
    play.setAttribute('aria-label', 'Ver episodios de ' + podcast.name);
    const img = node('img', '', 'station-logo logo-frame');
    img.alt = '';
    img.loading = 'lazy';
    img.referrerPolicy = 'no-referrer';
    RPPrivacy.artwork(img,podcast.logo,podcast);
    const artwork=node('span','','pod-artwork');
    const badge=node('span','','pod-unread'); badge.hidden=true; badge.setAttribute('aria-hidden','true');
    artwork.append(img); artwork.append(badge);
    play.append(artwork, node('strong', podcast.name), node('span', shortDescription(podcast.description, 69).text, 'tag'));
    const remove = node('button', '×', 'station-remove');
    remove.type = 'button';
    remove.title = 'Quitar de mi colección';
    remove.setAttribute('aria-label', 'Quitar ' + podcast.name);
    const controls = $('pod-order-controls').content.cloneNode(true);
    for (const item of controls.querySelectorAll('[aria-label]')) {
        item.setAttribute('aria-label', item.getAttribute('aria-label').replace('{nombre}', () => podcast.name));
    }
    card.append(play);
    card.append(remove, controls);
    return card;
}

function filterCollection() {
    const query = words($('pod-query').value);
    let visible = 0;
    for (const card of collection.children) {
        card.hidden = !matching(programs.get(card.dataset.id), query) || !(window.SnPodcastTools?.folderMatches(card.dataset.id)??true);
        if (!card.hidden) visible++;
    }
    $('pod-count').textContent = visible + ' de ' + selected.length + ' podcasts';
    $('pod-status').textContent = visible ? '' : selected.length ? 'No hay coincidencias.' : 'Añade tu primer podcast.';
    collection.dispatchEvent(new Event('dialfilter'));
}

function drawCollection() {
    const cards = new Map([...collection.children].map(card => [card.dataset.id, card]));
    const keep = new Set(selected);
    for (const [id, card] of cards) if (!keep.has(id)) card.remove();
    let index = 0;
    for (const id of selected) {
        const podcast = programs.get(id);
        if (!podcast) continue;
        const card = cards.get(id) || podcastCard(podcast);
        // Insert only the cards whose position changed. Keep focus and loaded artwork.
        if (collection.children[index] !== card) collection.insertBefore(card, collection.children[index] || null);
        index++;
    }
    filterCollection();
    for (const id of selected) window.RadioPodcastLibrary?.paintBadge(id);
}

function resultAction(button) {
    const id = button.dataset.id;
    const saved = selected.includes(id);
    button.classList.toggle('add-station', !saved);
    button.textContent = saved ? 'Ver en mi colección' : 'Añadir';
    button.setAttribute('aria-label', button.textContent + ' ' + button.dataset.name);
    button.disabled = saving;
}

function setSaving(value) {
    saving = value;
    collection.setAttribute('aria-busy', String(value));
    collection.dispatchEvent(new Event('dialbusy'));
    for (const button of list.querySelectorAll('button[data-id]')) resultAction(button);
}

function acceptSubscriptions(data) {
    if (!Array.isArray(data?.ids)||!Array.isArray(data?.podcasts)) return false;
    for (const id of selected) {
        if (programs.get(id)?.provider === 'podcastindex' && !data.ids.includes(id)) programs.delete(id);
    }
    for (const p of data.podcasts) programs.set(p.id,p);
    selected=data.ids;
    window.RadioPodcastLibrary?.subscriptions(selected);
    drawCollection();
    for (const button of list.querySelectorAll('button[data-id]')) resultAction(button);
    return true;
}

async function editPodcast(operation, fields) {
    if (saving) throw new Error('Espera a que se guarde el cambio anterior.');
    setSaving(true);
    try {
        const body = new URLSearchParams({...fields, operation, csrf:$('directory-dialog').dataset.csrf});
        let response;
        try {
            response = await fetch(operation==='confirm'?'index.php?account=fuentes':'index.php?account=podcasts', {method:'POST', body});
        } catch {
            throw new Error('No se pudo conectar con Sintonauta. Vuelve a intentarlo.');
        }
        const data = await response.json().catch(() => null);
        if (Array.isArray(data?.ids)) acceptSubscriptions(data);
        if (!response.ok || !Array.isArray(data?.ids)) throw new Error(data?.error || 'No se pudo guardar el cambio.');
    } finally {
        setSaving(false);
    }
}

collection.addEventListener('click', event => {
    const play = event.target.closest('.station-play');
    if (play && !play.disabled) open(programs.get(play.closest('.station').dataset.id));
});
$('pod-query').addEventListener('input', filterCollection);
window.RadioPodcastLibrary?.subscriptions(selected);
drawCollection();
RadioCollections.attachOrderControls({
    grid:collection, toggle:$('pod-order'), help:$('pod-order-help'), notice:$('pod-notice'),
    announcement:$('pod-announcement'), opener:$('pod-add'),
    model:{edit:editPodcast, get busy() {return saving}},
    collectionName:'colección', positionLabel:'de la colección visible'
});

function appendResults() {
    const fragment = document.createDocumentFragment();
    const end = Math.min(shown + batch, matches.length);
    for (; shown < end; shown++) {
        const podcast = matches[shown];
        const provider = podcast.opmlImported ? (podcast.directory ? podcast.directory+' · '+podcast.meta.host : 'RSS importado') : (providerNames[podcast.provider] || podcast.short);
        const row = RadioDirectoryUI.entry(podcast, [provider, shortDescription(podcast.description, 69).text]);
        if (podcast.meta) {
            row.classList.add('pi-result');
            row.querySelector('small').classList.add('pi-summary');
            const strong=row.querySelector('strong'), title=node('button',podcast.name,'pi-title');
            title.type='button';title.onclick=()=>openDetail(podcast,title);strong.replaceChildren(title);
            const details=discovery.cardMeta(podcast.meta);
            if (details.length) {
                const meta=node('small',details.join(' · '),'pi-meta');
                meta.title=meta.textContent;row.append(meta);
            }
        }
        if (podcast.directoryOnly) {
            const link = node('a', 'Ver ficha ↗', 'quiet');
            link.href = podcast.web; link.target = '_blank'; link.rel = 'noopener noreferrer';
            row.append(link); fragment.append(row); continue;
        }
        const button = node('button', '', 'quiet');
        button.type = 'button';
        if (podcast.entry) button.dataset.entry = String(podcast.entry);
        button.dataset.id = podcast.id;
        button.dataset.name = podcast.name;
        if (podcast.provider === 'podcastindex') button.dataset.query = $('pod-find').value.trim();
        resultAction(button);
        row.append(button);
        fragment.append(row);
    }
    list.append(fragment);
    more.hidden = shown >= matches.length;
}

function stopIndexSearch() {
    clearTimeout(searchTimer); searchTimer=null;
    indexRequest?.abort();
    indexRequest = null;
    return ++searchVersion;
}

function active(version) {
    return picker.open && version === searchVersion;
}

function clearRows(rows) {
    matches = rows;
    shown = 0;
    list.replaceChildren();
    appendResults();
}

const searchForm=$('pod-find-form'), jump=$('pi-jump'), resultsStart=$('pi-results-start');
function splitCatalog() {return getComputedStyle(resultsStart).overflowY==='auto';}
function readingResults() {
    if (jump.hidden || splitCatalog()) return false;
    const searchBottom=searchForm.getBoundingClientRect().bottom;
    if (resultsStart.getBoundingClientRect().top<=searchBottom+3) return true;
    const atEnd=pickerBody.scrollTop+pickerBody.clientHeight>=pickerBody.scrollHeight-2;
    return atEnd && $('pi-subject-title').getBoundingClientRect().bottom<searchBottom;
}
function updateJump() {
    if (jump.hidden || pickerBody.hidden || !picker.open) return;
    const up=readingResults();
    if (jump.dataset.up===String(up)) return;
    jump.dataset.up=String(up);
    jump.setAttribute('aria-controls',up?'pi-subjects':'pi-results-start');
    $('pi-jump-label').textContent=up?'Volver a filtros':'Resultados';
}
function scrollToResults() {
    if (splitCatalog()) resultsStart.scrollTop=0;
    else pickerBody.scrollTop+=resultsStart.getBoundingClientRect().top-searchForm.getBoundingClientRect().bottom;
    updateJump();
}
window.addEventListener('resize',updateJump);
jump.onclick=()=>{
    if (readingResults()) discovery.goToFilters();
    else {scrollToResults();resultsStart.focus({preventScroll:true});}
    updateJump();
};
function setTotalBadge(total) {
    const badge=$('pi-result-count');
    badge.hidden=!Number.isInteger(total);
    badge.textContent=badge.hidden?'':total.toLocaleString('es-ES');
}
function loading(value) {
    list.inert=value;
    list.setAttribute('aria-busy',String(value));
    if (value) {
        setTotalBadge(null);
        $('pod-total').textContent='Cargando catálogo…';
    }
}

async function browsePage(query, page, version) {
    const after = page > pageNumber ? nextCursor : cursors[page];
    const params = new URLSearchParams({pod_browse:'1',scope:'podcastindex',q:query,after:String(after),revision});
    discovery.parameters(params);
    indexRequest = new AbortController();
    $('pod-prev').disabled = $('pod-next').disabled = true;
    const response = await fetch('index.php?' + params, {signal:indexRequest.signal});
    const data = await response.json();
    if (!active(version)) return;
    if (!response.ok) throw new Error(data.error || 'No se pudo leer el catálogo.');
    if (data.mode === 'restart' || (page && data.mode === 'missing')) return filterDirectory(true);
    const wasReading=readingResults();
    discovery.received(data);
    loading(false);
    setTotalBadge(data.total);
    if (data.mode === 'missing') {
        indexRequest=null;
        clearRows([]);
        $('pod-total').textContent=data.notice;
        pickerBody.scrollTop=0;
        return;
    }
    if (data.mode !== 'snapshot' || !Array.isArray(data.podcasts)) throw new Error('Respuesta de catálogo no válida.');
    indexRequest=null;
    const moved = pageNumber !== page;
    cursors[page] = after;
    revision = data.revision;
    nextCursor = data.next;
    pageNumber = page;
    clearRows(data.podcasts);
    const start = page * batch + 1;
    const range = start.toLocaleString('es-ES') + '–' + (start + matches.length - 1).toLocaleString('es-ES');
    $('pod-total').textContent = matches.length
        ? (data.total === null ? 'Resultados ' + range : range + ' de ' + data.total.toLocaleString('es-ES') + ' fichas')
        : '0 resultados. Prueba a cambiar el texto o los filtros.';
    $('pod-paging').hidden = !page && nextCursor === null;
    $('pod-prev').disabled = page === 0;
    $('pod-next').disabled = nextCursor === null;
    if (moved || wasReading || splitCatalog()) scrollToResults();
    if (moved) $('pod-total').focus({preventScroll:true});
    updateJump();
}

function runDirectory(page, version, query) {
    if (!active(version)) return;
    $('pod-retry').hidden = true;
    loading(true);
    browsePage(query, page, version).catch(error => {
        if (!active(version) || error.name === 'AbortError') return;
        indexRequest=null;
        loading(false);clearRows([]);
        $('pod-total').textContent = error instanceof TypeError || error instanceof SyntaxError
            ? 'No se pudo cargar el catálogo. Vuelve a intentarlo.' : error.message;
        $('pod-retry').hidden = false;
        retryDirectory = () => navigatePage(page);
        $('pod-prev').disabled = pageNumber === 0;
        $('pod-next').disabled = nextCursor === null;
    });
}

function navigatePage(page) {
    const version = stopIndexSearch();
    const query = $('pod-find').value.trim().replace(/\s+/gu, ' ');
    runDirectory(page, version, query);
}

function filterDirectory(immediate = false) {
    if(sfSource.value!=='pi')return;
    const version = stopIndexSearch();
    if (!picker.open) return;
    discovery.resetSeed();
    const query = $('pod-find').value.trim().replace(/\s+/gu, ' ');
    cursors = [0]; pageNumber = 0; nextCursor = null; revision = '';
    $('pod-paging').hidden = $('pod-retry').hidden = true;
    $('pod-feedback').textContent = '';
    loading(true);
    if (immediate) runDirectory(0, version, query);
    else searchTimer = setTimeout(() => {searchTimer=null;runDirectory(0,version,query);},250);
}

function showResults() {
    $('pi-detail').hidden=true;pickerBody.hidden=false;
    requestAnimationFrame(()=>{(splitCatalog()?resultsStart:pickerBody).scrollTop=pickerScroll;detailOpener?.focus({preventScroll:true});updateJump();});
}

function paintDetail() {
    const p=detailShow;
    $('pi-detail-title').textContent=p.name;
    $('pi-detail-text').textContent=p.description || '';
    $('pi-detail-meta').textContent=[p.meta?.author,...discovery.cardMeta(p.meta)].filter(Boolean).join(' · ');
    const action=$('pi-detail-action');
    action.hidden=!!p.directoryOnly;action.disabled=saving;
    action.textContent=selected.includes(p.id)?'Ver episodios':'Añadir a mi colección';
    const web=$('pi-detail-web'); web.hidden=!p.web;
    if (p.web) web.href=p.web;
}
function openDetail(podcast,opener) {
    detailShow=podcast; detailOpener=opener;pickerScroll=(splitCatalog()?resultsStart:pickerBody).scrollTop;
    paintDetail();pickerBody.hidden=true;$('pi-detail').hidden=false;$('pi-detail-title').focus();
}
$('pi-back').onclick=showResults;
$('pi-detail-action').onclick=async()=>{
    const p=detailShow;
    if (selected.includes(p.id)) {
        picker.close();open(programs.get(p.id) || p,null,true);return;
    }
    try {
        $('pi-detail-action').disabled=true;
        await editPodcast('add',{id:p.id,entry:String(p.entry)});paintDetail();
    } catch (error) {$('pi-detail-text').textContent=error.message;$('pi-detail-action').disabled=false;}
};
// Sintonauta · independent directories
const sfSource=node('fieldset','','sf-tabs'), sfPanel=node('section','','pi-detail sf-panel'), sfForm=node('form');
sfSource.setAttribute('aria-label','Fuente de búsqueda');
sfSource.options=[];
for(const [id,title] of [['pi','Podcast Index'],['apple','Apple Podcasts'],['fyyd','Fyyd'],['url','Buscar RSS']]){
    const b=node('button',title);
    b.type='button';b.value=id;b.text=title;
    if(id==='url')b.setAttribute('aria-label','Añadir por URL');
    b.onclick=()=>{if(sfSource.value!==id){sfSource.value=id;sfSwitch();}};
    sfSource.options.push(b);sfSource.append(b);
}
Object.defineProperty(sfSource,'value',{
    get(){return this.querySelector('[aria-pressed=true]').value;},
    set(id){for(const b of this.options)b.setAttribute('aria-pressed',String(b.value===id));}
});
sfSource.value='pi';
$('pod-title').nextElementSibling.remove();
picker.querySelector('.directory-header').append(sfSource);
const sfInput=node('input'), sfGo=node('button','','quiet'), sfNote=node('p'), sfOut=node('div');
sfInput.required=true;sfInput.autocomplete='off';sfInput.style.width='100%';
sfInput.setAttribute('aria-label','Búsqueda o dirección pública');
sfOut.setAttribute('aria-live','polite');
sfPanel.hidden=true;sfPanel.style.overflowY='auto';sfPanel.style.overflowWrap='anywhere';
sfForm.append(sfInput,sfGo);sfPanel.append(sfForm,sfNote,sfOut);pickerBody.after(sfPanel);
const sfBrowse=node('div','','sf-browse'), sfMarket=node('select'), sfGenre=node('select'), sfTop=node('button','Ver top','quiet');
function sfOptions(el,label,values){
    el.setAttribute('aria-label',label);
    for(const [id,title] of values)el.add(new Option(title,id));
}
sfOptions(sfMarket,'País de Apple Podcasts',[["es", "Espa\u00f1a"], ["ar", "Argentina"], ["cl", "Chile"], ["co", "Colombia"], ["us", "EEUU"], ["mx", "M\u00e9xico"], ["pe", "Per\u00fa"], ["uy", "Uruguay"]]);
sfOptions(sfGenre,'Categoría del ranking',[["all", "Todas"], ["1301", "Arte"], ["1533", "Ciencias"], ["1309", "Cine y TV"], ["1303", "Comedia"], ["1488", "Cr\u00edmenes reales"], ["1545", "Deportes"], ["1321", "Econom\u00eda y empresa"], ["1304", "Educaci\u00f3n"], ["1483", "Ficci\u00f3n"], ["1511", "Gobierno"], ["1487", "Historia"], ["1305", "Infantil y familia"], ["1310", "M\u00fasica"], ["1489", "Noticias"], ["1502", "Ocio"], ["1314", "Religi\u00f3n y espiritualidad"], ["1512", "Salud y forma f\u00edsica"], ["1324", "Sociedad y cultura"], ["1318", "Tecnolog\u00eda"]]);
try{const m=localStorage.getItem('sf-market');if([...sfMarket.options].some(o=>o.value===m))sfMarket.value=m;}catch{}
const sfScope=node('select','','sf-scope');
sfOptions(sfScope,'Buscar por',[['any','Todo'],['title','Título'],['author','Autor']]);
sfTop.textContent='Mostrar top';sfTop.type='button';sfBrowse.hidden=true;sfBrowse.append(sfMarket,sfGenre,sfTop);sfForm.after(sfBrowse);
let sfLast=null;
const apNames={'1301':['Artes','arts'],'1533':['Ciencia','science'],'1309':['Cine y TV','tv'],'1303':['Comedia','comedy'],'1488':['Crímenes reales','search'],'1545':['Deportes','sports'],'1304':['Educación','education'],'1321':['Empresa','business'],'1483':['Ficción','fiction'],'1511':['Gobierno','civic'],'1487':['Historia','history'],'1305':['Infantil','kids'],'1310':['Música','music'],'1489':['Noticias','news'],'1502':['Ocio','leisure'],'1314':['Religión','religion'],'1512':['Salud','health'],'1324':['Sociedad','society'],'1318':['Tecnología','tech']};
function apIcon(id){
    const svg=document.createElementNS('http://www.w3.org/2000/svg','svg'),use=document.createElementNS(svg.namespaceURI,'use');
    svg.setAttribute('class','pi-icon');svg.setAttribute('width','16');svg.setAttribute('height','16');svg.setAttribute('aria-hidden','true');
    use.setAttribute('href','assets/podcast-filter-icons.svg#'+id);svg.append(use);return svg;
}
function apField(label,control){
    const field=node('label');field.append(node('span',label,'pi-field-label'),control);return field;
}
function apPane(options,chosen,reset,onPick){
    const pane=node('div','','pi-panel'),head=node('div','','pi-section-head'),clear=node('button','Restablecer filtros','pi-reset'),cats=node('div','','pi-categories');
    clear.type='button';clear.onclick=()=>{reset();paint();};
    head.append(node('strong','Categorías'),clear);pane.append(head,cats);
    function paint(){for(const b of cats.children)b.setAttribute('aria-pressed',String(chosen(b.value)));}
    for(const [key,name,icon] of options){
        const b=node('button','','pi-subject');b.type='button';b.value=key;
        b.append(apIcon(icon),apIcon('check'),document.createTextNode(name));
        b.onclick=()=>{onPick(key);paint();};cats.append(b);
    }
    paint();return pane;
}
const apLayout=node('div','','ap-layout'),apHome=node('button','Volver al top','pi-reset');
apHome.type='button';
sfBrowse.className='ap-sidebar';sfBrowse.id='ap-sidebar';sfOut.className='ap-output';
sfForm.after(apLayout);apLayout.append(sfBrowse,sfOut);sfPanel.append(sfNote);
function apSet(pane){
    sfBrowse.replaceChildren(...(pane?[pane]:[]));sfBrowse.hidden=!pane;
    apLayout.classList.toggle('ap-single',!pane);
}
function apTop(){
    if(sfSource.disabled)return;
    try{localStorage.setItem('sf-market',sfMarket.value);}catch{}
    sfFetch('chart',sfGenre.value);
}
const apOptions=[...sfGenre.options].slice(1).map(o=>[o.value,...apNames[o.value]]).sort((a,b)=>a[1].localeCompare(b[1],'es'));
function apChart(){
    const pane=apPane(apOptions,k=>sfGenre.value===k,()=>{
        sfGenre.value='all';sfMarket.value='es';sfScope.value='any';apTop();
    },k=>{sfGenre.value=sfGenre.value===k?'all':k;apTop();});
    const fields=node('div','','pi-first-row');
    fields.append(apField('País',sfMarket),apField('Buscar por',sfScope));
    pane.append(fields,sfTop);apSet(pane);
}
sfMarket.onchange=sfTop.onclick=apTop;
apHome.onclick=apTop;

function sfLink(url){
    const link=node('a','Apple Podcasts ↗','sf-link');
    link.href=url;link.target='_blank';link.rel='noopener noreferrer';return link;
}
function sfPaintChart(data){
    sfLast=data;sfOut.replaceChildren();
    const h=node('div','','sf-cap'), rail=node('div','','sf-rail');
    const label='Top '+data.chart.length+' · '+sfMarket.selectedOptions[0].text+' · '+sfGenre.selectedOptions[0].text;
    h.append(node('strong',label));
    for(const [mark,dir] of [['‹',-1],['›',1]]){
        const b=node('button',mark,'quiet');b.type='button';
        b.setAttribute('aria-label',dir<0?'Anteriores':'Siguientes');
        b.onclick=()=>rail.scrollBy({left:dir*rail.clientWidth*.85,behavior:'smooth'});h.append(b);
    }
    sfOut.append(h,rail);
    const controls=node('div','','sf-controls'),more=node('button','Ver los '+data.chart.length,'quiet'),news=node('button','Novedades del top','quiet');
    more.type=news.type='button';controls.append(more,news);sfOut.append(controls);
    news.onclick=()=>sfFetch('recent',sfGenre.value);
    let shown=0;
    function expand(end){
    for(const item of data.chart.slice(shown,end)){
        const card=node('article'), b=node('button'),pic=node('span','','sf-pic');
        b.type='button';b.setAttribute('aria-label','Ver ficha de '+item.name);
        pic.append(node('span',item.name.slice(0,2).toUpperCase()));
        if(item.logo){
            const img=node('img');img.alt='';img.loading='lazy';img.referrerPolicy='no-referrer';
            img.onerror=()=>img.remove();RPPrivacy.artwork(img,item.logo,{name:item.name,entry:item.url,provider:'podcastindex'});pic.append(img);
        }
        pic.append(node('b',String(item.rank)));
        b.append(pic,node('strong',item.name),node('small',item.author||item.genre));
        b.onclick=()=>sfFetch('preview',item.url);card.append(b,sfLink(item.url));rail.append(card);if(item.owned)card.append(node('span','✓ En tu biblioteca','sf-owned'));
    }
    shown=end;more.hidden=end>=data.chart.length;
    }
    expand(Math.min(10,data.chart.length));more.onclick=()=>{expand(data.chart.length);rail.scrollLeft=rail.children[10].offsetLeft-rail.children[0].offsetLeft;};
    sfOut.append(node('small',(data.stale?'Copia anterior':'Consultado')+' · '+new Date(data.at*1000).toLocaleString('es-ES')+' · Apple Podcasts. Algunos programas pueden carecer de RSS público.'));
}
let sfReturn=null;
function sfBack(){
    if(!sfReturn)return;
    const state=sfReturn;
    sfButton('‹ Volver a los resultados',()=>{
        sfOut.replaceChildren(...state.nodes);sfReturn=null;
        if(state.pane?.contains(sfTop))apChart();
        else apSet(state.pane);
        sfPanel.scrollTop=state.top;
        const rail=sfOut.querySelector('.sf-rail');
        if(rail)rail.scrollLeft=state.left;
        state.active?.focus({preventScroll:true});
    });
}
function sfSort(items,results,recent){
    const tools=node('div','','sf-sort'), order=node('select');
    sfOptions(order,'Ordenar resultados',[['base','Orden de Apple'],['az','Título A–Z'],['za','Título Z–A'],['date','Más recientes'],['old','Más antiguos'],['count','Más episodios'],['few','Menos episodios']]);
    if(recent)order.value='date';
    const note=node('small'), extra=node('details','','sf-extra'),grid=node('div'), content=node('select'), age=node('select'), min=node('input');
    sfOptions(content,'Contenido explícito',[['','Todo el contenido'],['no','Sin explícitos'],['yes','Solo explícitos']]);
    sfOptions(age,'Última actualización',[['','Cualquier fecha'],['7','Últimos 7 días'],['30','Últimos 30 días'],['90','Últimos 90 días'],['365','Último año']]);
    min.type='number';min.min='0';min.placeholder='Mín. episodios';min.setAttribute('aria-label','Mínimo de episodios');
    const selectedGenres=new Set();
    const options=apOptions;
    const pane=apPane(options,k=>selectedGenres.has(k),()=>{
        selectedGenres.clear();content.value=age.value=min.value='';order.value=recent?'date':'base';refresh();
    },k=>{if(selectedGenres.has(k))selectedGenres.delete(k);else selectedGenres.add(k);refresh();});
    const fields=node('div','','pi-first-row'),summary=node('summary','Otros filtros');
    summary.append(apIcon('down'));extra.className='pi-other';grid.className='pi-other-fields';
    grid.append(apField('Contenido',content),apField('Última actualización',age),apField('Mín. episodios',min));
    extra.append(summary,grid);
    fields.append(apField('País',sfMarket),apField('Buscar por',sfScope));
    pane.append(fields,extra,apHome);apSet(pane);
    tools.className='pi-toolbar';tools.append(node('label','Ordenar'),order);
    results.before(tools,note);

    const rows=[...results.children];
    function refresh(){
        const cutoff=age.value?new Date(Date.now()-(Number(age.value)-1)*86400000).toISOString().slice(0,10):'';
        const list=items.map((v,i)=>({v,i})).filter(({v})=>(!selectedGenres.size||(v.genreIds||[]).some(id=>selectedGenres.has(id)))&&(!content.value||v.explicit===content.value)&&v.count>=Number(min.value)&&v.date>=cutoff);
        const mode=order.value;
        if(['az','za'].includes(mode))list.sort((a,b)=>a.v.name.localeCompare(b.v.name,'es')*(mode==='az'?1:-1));
        if(['date','old'].includes(mode))list.sort((a,b)=>Number(!a.v.date)-Number(!b.v.date)||a.v.date.localeCompare(b.v.date)*(mode==='date'?-1:1));
        if(['count','few'].includes(mode))list.sort((a,b)=>(b.v.count-a.v.count)*(mode==='count'?1:-1));
        results.replaceChildren(...list.map(x=>rows[x.i]));
        if(!list.length)results.append(node('li','Sin coincidencias en estos resultados. Prueba otra categoría o restablece los filtros.'));
        note.textContent=list.length+' de '+items.length+' programas con RSS'+(recent?' del top seleccionado':'')+' · Fechas según Apple';
    }
    for(const input of [order,age,content,min])input.oninput=refresh;
    refresh();
}
let sfRun=0,sfAddress='';
function sfButton(text,fn){
    const b=node('button',text,'quiet');b.type='button';b.onclick=fn;sfOut.append(b);
}
const fyLive=picker.dataset.fyyd==='1';
function fyDemo(){
    sfForm.hidden=true;
    sfNote.textContent='Las consultas a Fyyd están desactivadas mientras se revisan las condiciones de uso.';
    const heading=node('h3','Fyyd · Demostración local');
    const list=node('ul','','directory-results');
    const row=RadioDirectoryUI.entry({name:'HistoCast'},['HistoCast','feeds.ivoox.com']);
    list.append(row);
    sfOut.append(heading,node('p','Ejemplo de una búsqueda por título. No se envían datos a Fyyd ni se añaden suscripciones.'),list);
    sfButton('Volver a Podcast Index',()=>{sfSource.value='pi';sfSwitch();});
}
const fyCategories={"100": "1301", "102": "1301", "103": "1301", "104": "1301", "105": "1301", "106": "1301", "107": "1301", "108": "1321", "109": "1321", "110": "1321", "111": "1321", "112": "1321", "113": "1321", "114": "1321", "115": "1303", "116": "1303", "117": "1303", "118": "1303", "119": "1304", "120": "1304", "121": "1304", "122": "1304", "123": "1304", "124": "1483", "125": "1483", "126": "1483", "127": "1483", "128": "1511", "129": "1487", "130": "1512", "131": "1512", "132": "1512", "133": "1512", "134": "1512", "135": "1512", "136": "1512", "137": "1305", "138": "1305", "139": "1305", "140": "1305", "141": "1305", "142": "1502", "143": "1502", "144": "1502", "145": "1502", "146": "1502", "147": "1502", "148": "1502", "149": "1502", "150": "1502", "151": "1310", "152": "1310", "153": "1310", "154": "1310", "155": "1489", "156": "1489", "157": "1489", "158": "1489", "159": "1489", "160": "1489", "161": "1489", "162": "1489", "163": "1314", "164": "1314", "165": "1314", "166": "1314", "167": "1314", "168": "1314", "169": "1314", "170": "1314", "171": "1533", "172": "1533", "173": "1533", "174": "1533", "175": "1533", "176": "1533", "177": "1533", "178": "1533", "179": "1533", "180": "1533", "181": "1324", "182": "1324", "183": "1324", "184": "1324", "185": "1324", "186": "1324", "187": "1545", "188": "1545", "189": "1545", "190": "1545", "191": "1545", "192": "1545", "193": "1545", "194": "1545", "195": "1545", "196": "1545", "197": "1545", "198": "1545", "199": "1545", "200": "1545", "201": "1545", "202": "1545", "203": "1318", "204": "1488", "205": "1309", "206": "1309", "207": "1309", "208": "1309", "209": "1309", "210": "1309"};
const fyTools=node('div','','fy-tools'),fyMode=node('select'),fyLang=node('select'),fyHot=node('button','Destacados','quiet');
sfOptions(fyMode,'Buscar en Fyyd',[['fyyd','Programas'],['fyepisodes','Episodios']]);
sfOptions(fyLang,'Idioma de los destacados',[['es','Español'],['ca','Catalán'],['de','Alemán'],['ar','Árabe'],['fr','Francés'],['nl','Neerlandés'],['en','Inglés'],['it','Italiano'],['fa','Persa'],['pl','Polaco'],['pt','Portugués'],['ru','Ruso'],['sv','Sueco']]);
fyHot.type='button';fyTools.hidden=true;fyTools.append(fyMode,fyLang,fyHot);sfForm.before(fyTools);
function fyStart(){
    if(saving||sfSource.value!=='fyyd'||!fyLive)return;
    fyMode.value='fyyd';sfInput.placeholder='Título del programa';sfFetch('fyhot',fyLang.value);
}
fyLang.onchange=fyHot.onclick=fyStart;
fyMode.onchange=()=>{
    sfRun++;sfGo.disabled=false;sfOut.replaceChildren();sfReturn=null;apSet(null);
    sfInput.placeholder=fyMode.value==='fyepisodes'?'Título del episodio':'Título del programa';
    sfInput.focus();
};
function fyEpisodes(d){
    apSet(null);
    sfOut.append(node('h3','Episodios · '+d.items.length),node('small','«Programa» abre la ficha para suscribirte. El episodio podría haber salido del RSS.'));
    const list=node('ul','','directory-results');sfOut.append(list);
    for(const it of d.items){
        const row=RadioDirectoryUI.entry(it,[it.date,it.seconds?Math.ceil(it.seconds/60)+' min':'']);
        const link=node('a','Episodio en Fyyd ↗','sf-link');
        link.href=it.url;link.target='_blank';link.rel='noopener noreferrer';
        row.querySelector('div').append(link);
        const b=node('button','Programa','quiet');b.type='button';b.onclick=()=>sfFetch('pick',it.key,d.batch);
        row.append(b);list.append(row);
    }
    if(!d.items.length)sfOut.append(node('p','Sin episodios con ese título. Prueba con menos palabras.'));
}
function fyPrograms(d,hot){
    const cards=[], chosen=new Set(),lang=node('select'),order=node('select'),note=node('small');
    sfOptions(lang,'Idioma de resultados',[['','Todos'],...Array.from(new Set(d.items.map(x=>x.language).filter(Boolean))).sort().map(v=>[v,v.toUpperCase()])]);
    sfOptions(order,'Ordenar',[['base','Orden de Fyyd'],['title','Título A–Z'],['date','Más recientes'],['count','Más episodios']]);
    function draw(){
        const rows=cards.filter(({it})=>(!lang.value||it.language===lang.value)&&(!chosen.size||it.cats.some(id=>chosen.has(fyCategories[id]))));
        if(order.value==='title')rows.sort((a,b)=>a.it.name.localeCompare(b.it.name,'es'));
        if(order.value==='date')rows.sort((a,b)=>b.it.date.localeCompare(a.it.date));
        if(order.value==='count')rows.sort((a,b)=>b.it.count-a.it.count);
        list.replaceChildren(...rows.map(r=>r.el));list.scrollLeft=0;
        note.textContent=rows.length?rows.length+' de '+cards.length+' programas · Filtros sobre esta lista.':'Sin coincidencias en esta lista. Restablece los filtros o busca otro título.';
    }
    const pane=apPane(apOptions,k=>chosen.has(k),()=>{chosen.clear();lang.value='';order.value='base';draw();},k=>{if(chosen.has(k))chosen.delete(k);else chosen.add(k);draw();});
    const fields=node('div','','pi-first-row');fields.append(apField('Idioma',lang),apField('Ordenar',order));pane.append(fields);apSet(pane);
    const list=node(hot?'div':'ul','',hot?'sf-rail':'directory-results');
    if(hot){
        const h=node('div','','sf-cap');h.append(node('strong','Destacados · '+fyLang.selectedOptions[0].text));
        for(const [text,dir] of [['‹',-1],['›',1]]){
            const b=node('button',text,'quiet');b.type='button';b.setAttribute('aria-label',dir<0?'Anteriores':'Siguientes');b.onclick=()=>list.scrollBy({left:dir*list.clientWidth*.85,behavior:'smooth'});h.append(b);
        }
        sfOut.append(h,node('small','Actividad de los últimos ocho días según Fyyd.'));
    }else list.id='sf-results';
    sfOut.append(list,note);
    for(const it of d.items){
        const p={...it,entry:it.key,provider:'podcastindex',meta:{host:it.host}};
        const el=hot?node('article'):RadioDirectoryUI.entry(p,[it.author,it.host]);
        const b=node('button',hot?'':it.owned?'✓ Añadido':'Ver ficha',hot?'':'quiet');
        b.type='button';b.onclick=()=>sfFetch('pick',it.key,d.batch);
        if(hot){
            const pic=node('span','','sf-pic');pic.append(node('span',it.name.slice(0,2).toUpperCase()));
            if(it.logo){
                const img=node('img');img.alt='';img.loading='lazy';img.referrerPolicy='no-referrer';img.onerror=()=>img.remove();
                RPPrivacy.artwork(img,it.logo,p);pic.append(img);
            }
            b.append(pic,node('strong',it.name),node('small',it.owned?'✓ En tu biblioteca':it.author||it.host));
        }else{
            el.classList.add('pi-result');
            const title=node('button',it.name,'pi-title');title.type='button';title.onclick=b.onclick;title.disabled=it.owned;
            el.querySelector('strong').replaceWith(title);
            el.append(node('small',[it.language,it.date,it.count?it.count+' ep.':''].filter(Boolean).join(' · '),'pi-meta'));
        }
        b.disabled=it.owned;el.append(b);cards.push({it,el});
    }
    draw();
}

const rssBox=node('section','','rss-box'), rssName=node('input'),rssFind=node('button','Buscar','quiet'),rssWeb=node('a','Buscar en toda la web ↗','sf-link');
rssName.type='search';rssName.maxLength=80;rssName.placeholder='Nombre del podcast';rssName.setAttribute('aria-label','Nombre del podcast');
rssFind.type='button';rssWeb.target='_blank';rssWeb.rel='noopener noreferrer';
const rssLine=node('div','','rss-line');
rssLine.append(rssName,rssFind);
rssBox.append(node('strong','Buscar por nombre · Feedly'),rssLine,rssWeb,node('small','Buscar envía el título a Feedly. El enlace externo abre Google sin limitar la búsqueda a ningún sitio. Copia la dirección del programa y pégala debajo.'),node('strong','URL del programa, página web o RSS'));
rssBox.hidden=true;sfForm.before(rssBox);
function rssUpdate(){
    const q=rssName.value.trim();
    if(q.length<2||/:\/\/|@|^www\./i.test(q)){rssWeb.removeAttribute('href');rssFind.disabled=true;}
    else{rssWeb.href='https://www.google.com/search?q='+encodeURIComponent('"'+q+'" podcast RSS');rssFind.disabled=false;}
}
rssName.oninput=()=>{if(saving)return;$('pod-find').value=rssName.value;sfRun++;sfGo.disabled=false;sfOut.replaceChildren();rssUpdate();};
rssName.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();rssFind.click();}};
rssFind.onclick=()=>{if(!saving)sfFetch('rsssearch',rssName.value.trim());};
function rssResults(d){
    sfOut.append(node('h3',d.source==='Feedly'?'Resultados de Feedly':'RSS publicados por la página'));
    if(!d.rssList.length){sfOut.append(node('p','Sin resultados. Puedes buscar en toda la web y pegar el enlace del programa.'));return;}
    sfOut.append(node('small','Elige un feed para comprobar si contiene episodios de audio.'));
    const list=node('ul','','directory-results');
    for(const item of d.rssList){
        const row=RadioDirectoryUI.entry(item,[item.address||'Sin RSS público compatible']);
        const open=node('button',item.owned?'Ya añadido':'Ver ficha','quiet');
        open.type='button';open.disabled=!item.key||item.owned;
        open.onclick=()=>sfFetch('pick',item.key,d.batch);row.append(open);list.append(row);
    }
    sfOut.append(list);
}

function sfSwitch(){
    fyTools.hidden=true;sfForm.hidden=false;
    stopIndexSearch();sfRun++;sfGo.disabled=false;
    const pi=sfSource.value==='pi', url=sfSource.value==='url';
    rssBox.hidden=!url;
    if(url){rssName.value=$('pod-find').value;rssUpdate();}
    pickerBody.hidden=!pi;$('pi-detail').hidden=true;sfPanel.hidden=pi;sfOut.replaceChildren();
    sfReturn=null;apSet(null);sfLast=null;sfPanel.scrollTop=0;
    if(pi){filterDirectory(true);return;}
    sfInput.type=url?'url':'search';sfInput.maxLength=url?2048:80;
    sfInput.value=url?sfAddress:$('pod-find').value;
    sfInput.placeholder=url?'https://… (RSS, web, iVoox o Apple)':'Título o autor';
    sfGo.textContent=url?'Vista previa':'Buscar';
    sfNote.textContent=url?'Solo enlaces públicos. El servidor consultará la dirección, sus redirecciones y el RSS anunciado. Los enlaces de Apple usan iTunes. No pegues enlaces privados.':'Al abrir Apple se consulta el top del país y categoría elegidos. Buscar envía el texto a Apple. Novedades consulta los datos del top. Las fichas leen el RSS. Se reutilizan hasta tres resultados de búsqueda durante 10 min en esta sesión. El país se recuerda en este dispositivo.';
    if(sfSource.value==='fyyd'){
        if(!fyLive){fyDemo();return;}
        fyTools.hidden=false;
        sfNote.textContent='Fyyd recibe el idioma de los destacados al abrir esta pestaña y el título al buscar. Las fichas consultan el RSS del editor. Las portadas externas dependen de tus permisos. Destacados en caché hasta 24 h y búsquedas durante 10 min.';
        const policy=node('a','Privacidad de Fyyd ↗','sf-link');policy.href='https://fyyd.de/privacy-policy';policy.target='_blank';policy.rel='noopener noreferrer';sfNote.append(policy);
        fyStart();return;
    }
    if(url){if(!rssName.value)sfInput.focus();}else sfFetch('chart',sfGenre.value);
}

sfInput.oninput=()=>{
    if(sfSource.value==='url'){sfAddress=sfInput.value;rssUpdate();}
    else $('pod-find').value=sfInput.value;
    sfRun++;sfOut.replaceChildren();sfGo.disabled=false;
    if(sfSource.value==='apple')apChart();else if(sfSource.value==='fyyd')apSet(null);
};
sfForm.onsubmit=e=>{e.preventDefault();if(sfSource.value==='fyyd'&&!fyLive)return;sfFetch(sfSource.value==='url'?'preview':sfSource.value==='fyyd'?fyMode.value:sfSource.value,sfInput.value.trim());};
async function sfFetch(operation,value,batch=''){
    sfReturn=(sfSource.value==='url'?operation==='pick':['apple','fyyd'].includes(sfSource.value))&&['pick','preview','recent'].includes(operation)?
        {pane:sfBrowse.firstChild,nodes:[...sfOut.childNodes],top:sfPanel.scrollTop,left:sfOut.querySelector('.sf-rail')?.scrollLeft||0,active:document.activeElement}:null;
    if(operation!=='preview')sfLast=null;
    if(operation==='chart'||operation==='apple')apChart();
    if(operation==='preview'||operation==='pick'||operation.startsWith('fy'))apSet(null);
    const n=++sfRun;
    rssFind.disabled=true;sfPanel.scrollTop=0;sfOut.textContent='Consultando…';sfGo.disabled=true;
    try{
        const body=new URLSearchParams({operation,value,batch,scope:sfScope.value,market:sfMarket.value,csrf:$('directory-dialog').dataset.csrf});
        const r=await fetch('index.php?account=fuentes',{method:'POST',body});
        const d=await r.json();
        if(n!==sfRun||!picker.open)return;
        if(!r.ok||d.error)throw new Error(d.error||'No se pudo completar la consulta.');
        sfOut.replaceChildren();
        if(d.rssList){rssResults(d);return;}
        if(d.chart){sfPaintChart(d);return;}
        if(operation==='fyepisodes'){fyEpisodes(d);return;}
        if(operation==='fyhot'||operation==='fyyd'){
            fyPrograms(d,operation==='fyhot');
            if(!d.items.length)for(const opt of sfSource.options)if(opt.value!=='fyyd')sfButton(opt.text,()=>{sfSource.value=opt.value;sfSwitch();});
            return;
        }
        if(d.items){
            const results=node('ul','','directory-results');
            results.id='sf-results';
            results.setAttribute('aria-label',operation==='fyyd'?'Resultados de Fyyd':'Resultados de Apple Podcasts');
            sfOut.append(results);
            for(const item of d.items){
                const row=RadioDirectoryUI.entry({...item,entry:item.key,provider:'podcastindex',meta:{host:item.host}},[item.author||item.host]);
                row.classList.add('pi-result');
                row.querySelector('small').classList.add('pi-summary');
                const title=node('button',item.name,'pi-title'), open=node('button','Ver ficha','quiet');
                title.type=open.type='button';
                open.setAttribute('aria-label','Ver ficha de '+item.name);
                title.onclick=open.onclick=()=>sfFetch('pick',item.key,d.batch);
                row.querySelector('strong').replaceChildren(title);
                if(item.owned){open.textContent='✓ Añadido';open.disabled=title.disabled=true;open.setAttribute('aria-label','Ya en tu biblioteca');}
                row.append(open);
                const details=[item.language,item.genre,item.explicit==="yes"?"Explícito":"",item.count>0?item.count+' ep.':'',item.date,item.author?item.host:''].filter(Boolean);
                if(details.length)row.append(node('small',details.join(' · '),'pi-meta'));
                results.append(row);
            }
            if(d.items.length){sfSort(d.items,results,operation==='recent');}
            if(operation==='recent'){sfBack();sfOut.prepend(sfOut.lastChild);}
            if(!d.items.length){
                sfOut.append(node('p','Sin resultados con RSS público.'));
                for(const opt of sfSource.options)if(opt.value!==sfSource.value&&(opt.value!=='fyyd'||fyLive))sfButton(opt.text,()=>{sfSource.value=opt.value;sfSwitch();});
            }
            return;
        }
        sfBack();
        const p=d.show,img=node('img','','station-logo logo-frame');
        img.alt='';img.referrerPolicy='no-referrer';RPPrivacy.artwork(img,p.logo,p);
        sfOut.append(img,node('h3',p.name),node('p',p.author||'Autor desconocido'),node('p',p.description||'Sin descripción'),
          node('p',p.directory+' · RSS en '+p.meta.host),node('p',d.count+(d.count===1000?' o más':'')+' episodios en el feed · Último: '+(d.date||'sin fecha')));
        sfButton('Confirmar suscripción',async()=>{
            if(saving)return;
            rssName.disabled=fyHot.disabled=fyMode.disabled=fyLang.disabled=sfScope.disabled=sfMarket.disabled=sfGenre.disabled=sfTop.disabled=sfSource.disabled=sfInput.disabled=sfGo.disabled=true;
            sfOut.textContent='Guardando…';
            try{
                await editPodcast('confirm',{value:d.token});
                picker.close();
            }catch(e){sfOut.textContent=e.message;}
            finally{rssName.disabled=fyHot.disabled=fyMode.disabled=fyLang.disabled=sfScope.disabled=sfMarket.disabled=sfGenre.disabled=sfTop.disabled=sfSource.disabled=sfInput.disabled=sfGo.disabled=false;}
        });
    }catch(e){if(n===sfRun){sfOut.textContent=e instanceof SyntaxError?'Respuesta no válida. Vuelve a intentarlo.':e.message;sfBack();}}
    finally{if(n===sfRun){sfGo.disabled=false;rssUpdate();}}
}
picker.addEventListener('close',()=>{sfLast=sfReturn=null;sfRun++;sfPanel.hidden=true;sfSource.value='pi';sfOut.replaceChildren();sfAddress='';rssName.value='';rssUpdate();sfInput.value='';restartOnOpen=true;});

$('pod-add').addEventListener('click', () => {
    pickerBody.hidden=false;$('pi-detail').hidden=true;
    discovery.open();
    picker.showModal();$('pod-title').focus({preventScroll:true});
    pickerBody.scrollTop=resultsStart.scrollTop=$('pi-filter-column').scrollTop=0;updateJump();
    if (!matches.length || restartOnOpen || !$('pod-retry').hidden) filterDirectory(true);
    else for (const button of list.querySelectorAll('button[data-id]')) resultAction(button);
    restartOnOpen=false;
});
$('pod-close').addEventListener('click', () => picker.close());
picker.addEventListener('close', ()=>{restartOnOpen=!!indexRequest || searchTimer!=null;stopIndexSearch();discovery.close();});
$('pod-retry').addEventListener('click', () => retryDirectory());
$('pod-prev').addEventListener('click', () => navigatePage(pageNumber - 1));
$('pod-next').addEventListener('click', () => navigatePage(pageNumber + 1));
$('pod-find').addEventListener('input', () => filterDirectory());
searchForm.addEventListener('submit',event=>{
    event.preventDefault();
    if (searchTimer!=null) filterDirectory(true);
    else if (!$('pod-retry').hidden) retryDirectory();
});
more.addEventListener('click', appendResults);
pickerBody.addEventListener('scroll', () => {
    updateJump();
    if (picker.open && !more.hidden && pickerBody.scrollHeight - pickerBody.scrollTop - pickerBody.clientHeight < 240) appendResults();
}, {passive:true});
list.addEventListener('click', async event => {
    const button = event.target.closest('button[data-id]');
    if (!button || button.disabled) return;
    const id = button.dataset.id;
    if (selected.includes(id)) {
        picker.close();
        const card = [...collection.children].find(item => item.dataset.id === id);
        if (!card) return;
        if (card.hidden) {$('pod-query').value = ''; filterCollection()}
        card.style.scrollMarginTop = ($('pod-order').closest('.dial-tools').offsetHeight + 12) + 'px';
        card.scrollIntoView({block:'start'});
        const play = card.querySelector('.station-play');
        (play.disabled ? card.querySelector('.station-handle') : play).focus({preventScroll:true});
        return;
    }
    try {
        $('pod-feedback').textContent = 'Añadiendo «' + button.dataset.name + '»…';
        await editPodcast('add', {id, entry:button.dataset.entry || '', query:button.dataset.query || ''});
        $('pod-feedback').textContent = 'Has añadido «' + programs.get(id).name + '» a tu colección.';
    } catch (err) {
        $('pod-feedback').textContent = err.message;
    }
});

function setArtwork(thumb, episode, podcast) {
    thumb.textContent = podcast.short || '♪';
    const img = node('img');
    img.alt = '';
    img.loading = 'lazy';
    img.decoding = 'async';
    const saved=programs.get(podcast.id);
    const source=saved && saved!==podcast ? {...podcast,
        coverAlternates:[...(podcast.coverAlternates||[]),saved.logo,...(saved.coverAlternates||[])]} : podcast;
    RPPrivacy.artwork(img,episode.photo||episode.image,source,episode);
    thumb.append(img);
}

// Reuse the RSS returned by the existing new-episode check, without fetching feeds for images.
function refreshCover(id,urls,ivoox){
    const show=programs.get(id);
    if(!show || !Array.isArray(urls) || !urls.length)return;
    const known=[show.logo,...(show.coverAlternates||[])];
    const added=urls.filter(u=>typeof u==='string' && u && !known.includes(u));
    const newHost=ivoox && !RPPrivacy.related(show);
    if(!added.length&&!newHost)return;
    if(newHost)show.meta={...show.meta,host:'iVoox'};
    show.coverAlternates=[...added,...(show.coverAlternates||[])].slice(0,6);
    const img=collection.querySelector('[data-id="'+CSS.escape(id)+'"] .pod-artwork img');
    if(img && (newHost||!img.naturalWidth||img.getAttribute('src')==='assets/icon-192.png'))
        RPPrivacy.artwork(img,show.logo,show);
}
document.addEventListener('radio-feed-art',({detail})=>refreshCover(detail.id,detail.urls,detail.ivoox));

const previewResults = new Map();
const previewCards = new WeakMap();
const visiblePreviews = new Set();
let checkingPreviews = false;

async function checkVisiblePreviews() {
    if (checkingPreviews) return;
    checkingPreviews = true;
    try {
        while (visiblePreviews.size) {
            const row = visiblePreviews.values().next().value;
            visiblePreviews.delete(row);
            if (!row.isConnected || !row.getClientRects().length) continue;
            const {episode, showId, update} = previewCards.get(row);
            let result = previewResults.get(episode.url);
            if (result === undefined) {
                const abort = new AbortController();
                const timer = setTimeout(() => abort.abort(), 10000);
                try {
                    const query = new URLSearchParams({podcast:showId, preview:episode.id});
                    const response = await fetch('index.php?' + query, {signal:abort.signal});
                    if (response.ok) {
                        result = (await response.json()).preview;
                        if (typeof result === 'boolean') previewResults.set(episode.url, result);
                    }
                } catch {
                    // The publisher's RSS notice remains visible when verification is unavailable.
                } finally {
                    clearTimeout(timer);
                }
            }
            if (result === true) {
                episode.preview = true;
                update();
            }
        }
    } finally {
        checkingPreviews = false;
    }
}

const previewObserver = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
    for (const entry of entries) {
        if (entry.isIntersecting) visiblePreviews.add(entry.target);
        else visiblePreviews.delete(entry.target);
    }
    checkVisiblePreviews();
}) : null;

function stopPreviewChecks() {
    previewObserver?.disconnect();
    visiblePreviews.clear();
}

function durationLabel(value) {
    if (!value) return '';
    if (!/^\d+$/.test(value)) return value;
    const seconds = Number(value), minutes = Math.floor(seconds / 60);
    return (minutes >= 60 ? Math.floor(minutes / 60) + ':' : '')
        + String(minutes % 60).padStart(minutes >= 60 ? 2 : 1, '0') + ':' + String(seconds % 60).padStart(2, '0');
}

function syncEpisodeButtons() {
    const player = window.RadioPlayer;
    for (const button of document.querySelectorAll('button.episode-play')) {
        const active = player.episodeId === button.dataset.id;
        const playing = active && player.playing;
        button.classList.toggle('is-playing', playing);
        button.closest('.episode').classList.toggle('is-current', active);
        const label = (playing ? 'Pausar' : button.dataset.action) + ' · ' + button.dataset.title;
        button.setAttribute('aria-label', label);
        button.title = label;
    }
    updateShuffle();
}
document.addEventListener('radio-player-change', syncEpisodeButtons);

function displayTitle(episode,podcast){
    const title=episode.title || '';
    const name=podcast.name || '';
    if (name && title.slice(0,name.length).toLowerCase()===name.toLowerCase()) {
        const match=title.slice(name.length).match(/^\s*[-–—:|·]\s*(.+)$/u);
        if (match) return match[1];
    }
    return title;
}
function episodeRow(episode, source, afterPlay=null) {
    const podcast = episode.show || source.show;
    episode.displayTitle=displayTitle(episode,podcast);
    const row = node('article', '', 'episode');
    const line = node('div', '', 'episode-line');
    const thumb = node('span', '', 'episode-thumb');
    thumb.setAttribute('aria-hidden', 'true');
    setArtwork(thumb, episode, podcast);
    const copy = node('div', '', 'episode-copy');
    const heading = node('h3');
    const title = node('button', '', 'episode-title');
    title.type = 'button';
    title.title = episode.title;
    title.append(node('span', episode.displayTitle || episode.title || 'Episodio sin título'));
    heading.append(title);
    const excerpt = node('p', episode.description || '', 'episode-excerpt');
    const meta = node('div', '', 'episode-meta');
    const date = episode.date ? episode.date.split('-').reverse().join('/') : '';
    const length = durationLabel(episode.duration);
    const facts = node('span', [afterPlay ? podcast.name : '',date, length].filter(Boolean).join(' · '));
    const badge = node('span', '', 'episode-availability');
    meta.append(facts, badge);
    if(window.SnPodcastTools)meta.append(window.SnPodcastTools.stateChip(episode));
    copy.append(excerpt, meta);
    if(window.SnPodcastTools)copy.append(window.SnPodcastTools.progressBar(episode));

    const available = !!episode.url && !episode.restricted;
    const action = node(available ? 'button' : 'a', '', 'episode-play');
    const detail = node('div', '', 'episode-detail');
    detail.id = (afterPlay ? 'library-detail-' : 'episode-detail-') + episode.id;
    detail.hidden = true;
    title.setAttribute('aria-controls', detail.id);
    title.setAttribute('aria-expanded', 'false');
    title.onclick = () => {
        detail.hidden = !detail.hidden;
        title.setAttribute('aria-expanded', String(!detail.hidden));
        row.classList.toggle('is-open', !detail.hidden);
    };
    row.addEventListener('click', event => {
        if (event.target.closest('button,a,input,select,textarea,label,summary') || window.getSelection()?.toString()) return;
        title.click();
    });
    if (available) {
        action.type = 'button';
        action.dataset.id = episode.id;
        action.dataset.title = episode.title;
        action.onclick = () => {window.RadioPlayer.playEpisode(podcast,episode,source);afterPlay?.();};
    } else {
        action.href = episode.web || podcast.web;
        action.target = '_blank';
        action.rel = 'noopener noreferrer';
        action.setAttribute('aria-label', 'Abrir en origen · ' + episode.title);
    }
    line.append(heading, thumb, copy, action);
    const full = node('p', episode.description || 'Sin descripción.', 'episode-text');
    const notice = node('p', '', 'episode-access');
    const web = node('a');
    web.href = episode.web || podcast.web;
    web.target = '_blank';
    web.rel = 'noopener noreferrer';
    detail.append(full, notice, web);
    detail.append(RadioEpisodeActions.actions(podcast,episode));
    row.append(line, detail);

    function update() {
        const preview = episode.preview === true && !episode.restricted;
        badge.textContent = episode.restricted ? 'Solo mecenas' : !available ? 'Sin audio' : preview ? 'Solo adelanto' : episode.originals ? 'Posible adelanto' : '';
        badge.hidden = !badge.textContent;
        notice.textContent = episode.restricted ? 'Episodio exclusivo para mecenas.' : preview || episode.originals
            ? (preview ? 'Solo adelanto en Sintonauta.' : 'Posible adelanto de iVoox Originals.') + (length ? ' Duración según iVoox: ' + length + '.' : '') : '';
        notice.hidden = !notice.textContent;
        web.textContent = preview || episode.originals ? 'Episodio completo en iVoox ↗' : 'Ver episodio en origen ↗';
        if (available) {
            action.dataset.action = preview ? 'Escuchar adelanto' : 'Escuchar';
            const playing = window.RadioPlayer.episodeId === episode.id && window.RadioPlayer.playing;
            const label = (playing ? 'Pausar' : action.dataset.action) + ' · ' + episode.title;
            action.setAttribute('aria-label', label);
            action.title = label;
        }
    }
    if (previewResults.get(episode.url) === true) episode.preview = true;
    update();
    if (!RPPrivacy.blocked(podcast,episode) && episode.checkPreview && available && !previewResults.has(episode.url)) {
        previewCards.set(row, {episode, showId:podcast.id, update});
        if (previewObserver) previewObserver.observe(row);
        else {visiblePreviews.add(row); queueMicrotask(checkVisiblePreviews)}
    }
    return row;
}

let filterVersion = 0, visibleRows = new Map(), expanding = false, archiveError = false;
const sentinel = $('episode-sentinel');
function resetRows(){
    stopPreviewChecks();
    visibleRows.clear();
    $('episodes').replaceChildren();
    filterVersion++;
    expanding=false;
    archiveError=false;
    $('archive-retry').hidden=true;$('sn-episode-more').hidden=true;
    $('older-status').textContent='';
}
function matchingEpisodes(source) {
    const query=words($('episode-search').value);
    const state=$('sn-episode-filter').value;
    return source.episodes.filter(e=>(!query.length||query.every(q=>RadioFilters.normalize(e.title+' '+e.description).includes(q)))&&(state==='all'||window.SnPodcastTools?.state(e.id)===state));
}
function render() {
    if (!feed) return;
    const filtered=matchingEpisodes(feed), visible=filtered.slice(0,limit), total=feed.episodes.length;
    const count=$('episode-count');
    count.textContent=visible.length+'/'+total;
    count.title=visible.length+' visibles · '+filtered.length+' coincidencias · '+total+' episodios cargados';
    count.setAttribute('aria-label',count.title);
    const container=$('episodes');
    container.querySelector('.no-matches')?.remove();
    const keep=new Set(visible.map(e=>e.id));
    for(const [id,row] of visibleRows){if(!keep.has(id)&&row.isConnected)row.remove();}
    visible.forEach((episode,index)=>{
        let row=visibleRows.get(episode.id);
        if (!row) { row=episodeRow(episode,feed); visibleRows.set(episode.id,row); }
        if (container.children[index]!==row) container.insertBefore(row,container.children[index] || null);
    });
    if (!visible.length) container.append(node('p',total?'No hay episodios con esa búsqueda.':'No hay episodios disponibles.','no-matches'));
    const statusFilter=$('sn-episode-filter').value!=='all';
    sentinel.hidden=archiveError || !(visible.length<filtered.length || (!statusFilter&&feed.hasOlder));
    $('sn-episode-more').hidden=!(statusFilter&&feed.hasOlder&&!archiveError);
    $('sn-episode-more').disabled=expanding;
    syncEpisodeButtons();
}
async function fillPage(source,version) {
    if (expanding) return;
    expanding=true;
    const statusFilter=$('sn-episode-filter').value!=='all',searching=!!$('episode-search').value.trim()||statusFilter;
    let scanned=0;
    const active=()=>feed===source && filterVersion===version && !$('podcast-panel').hidden && !document.hidden;
    try {
        if (searching) await new Promise(resolve=>setTimeout(resolve,450));
        while (active() && source.hasOlder && matchingEpisodes(source).length<limit && (!statusFilter||scanned<2)) {
            scanned++;
            $('older-status').textContent=searching?'Buscando en el archivo · '+source.episodes.length+' episodios revisados…':'Cargando episodios…';
            await source.loadOlder();
            if (searching && active()) {
                render();
                await new Promise(resolve=>setTimeout(resolve,600));
            }
        }
        if (feed===source && filterVersion===version) $('older-status').textContent='';
    } catch {
        if (feed===source && filterVersion===version) {
            archiveError=true; $('archive-retry').hidden=false;
            $('older-status').textContent='No se pudo cargar la siguiente página.';
        }
    } finally {
        if (feed===source && filterVersion===version) { expanding=false; render(); }
    }
}
function nearEnd(){
    if (!feed || expanding || archiveError || sentinel.hidden || $('podcast-panel').hidden || $('episode-panel').hidden) return;
    if (sentinel.getBoundingClientRect().top>window.innerHeight+140) return;
    if (matchingEpisodes(feed).length>=limit) limit+=20;
    render();
    fillPage(feed,filterVersion);
}
if ('IntersectionObserver' in window) {
    new IntersectionObserver(entries=>{if(entries.some(e=>e.isIntersecting)) nearEnd()},{rootMargin:'0px 0px 140px 0px'}).observe(sentinel);
} else {
    window.addEventListener('scroll',nearEnd,{passive:true});
    window.addEventListener('resize',nearEnd);
}
$('archive-retry').onclick=()=>{
    if(!feed)return;
    archiveError=false; $('archive-retry').hidden=true;
    fillPage(feed,filterVersion);
};
function appendUnique(episodes, incoming){
 const known=new Set(episodes.map(e=>e.id));
 const before=episodes.length;
 for(const episode of incoming){
  if(known.has(episode.id))continue;
  known.add(episode.id);
  episodes.push(episode);
 }
 return episodes.length-before;
}
async function fetchEpisodes(podcast, page, abort = new AbortController()) {
    if (RPPrivacy.blocked(podcast)) throw new Error('La conexión con iVoox está desactivada. Revisa Mi cuenta.');

    const query = new URLSearchParams({podcast:podcast.id});
    if (page > 1) query.set('page', String(page));
    const timer = setTimeout(() => abort.abort(), 30000);
    try {
        const response = await fetch('index.php?' + query, {signal:abort.signal, credentials:'same-origin'});
        const data = await response.json();
        if (!response.ok || !Array.isArray(data.episodes)) throw new Error(data.error || 'No se pudo cargar el podcast.');
        if(data.show?.id===podcast.id){
            refreshCover(podcast.id,[data.show.logo,...(data.show.coverAlternates||[])],RPPrivacy.related(data.show));
            data.show.coverAlternates=[...new Set([...(data.show.coverAlternates||[]),podcast.logo,...(podcast.coverAlternates||[])])];
        }
        for (const episode of data.episodes) {
            episode.page = page;
            episode.displayTitle=displayTitle(episode,data.show || podcast);
        }
        return data;
    } finally {clearTimeout(timer)}
}
function makeFeed(podcast, page, data) {
    const source = {show:data.show || podcast, episodes:[], page, firstPage:page, hasOlder:!!data.has_more,
        stale:data.stale, savedOnly:!!data.savedOnly, pending:null, newer:null, loadOlder(){return loadOlder(this)},
        loadNewer() {
            if (this.firstPage<=1) return Promise.resolve();
            if (!this.newer) this.newer=prependPage(this).finally(()=>{this.newer=null});
            return this.newer;
        }
    };
    appendUnique(source.episodes, data.episodes);
    return source;
}
async function prependPage(source) {
    const page=source.firstPage-1, data=await fetchEpisodes(source.show,page);
    const merged=[];
    appendUnique(merged,data.episodes);
    appendUnique(merged,source.episodes);
    const added=merged.length-source.episodes.length;
    const visible=feed===source && !$('podcast-panel').hidden && !$('episode-panel').hidden;
    const headerBottom=$('episode-header').getBoundingClientRect().bottom;
    const anchor=visible && [...$('episodes').children].find(row=>row.getBoundingClientRect().bottom>headerBottom);
    const before=anchor && anchor.getBoundingClientRect().top;
    source.episodes=merged; source.firstPage=page;
    if (feed===source) {
        limit+=added; render(); $('archive-newest').hidden=page===1;
        if (anchor?.isConnected) window.scrollBy(0,anchor.getBoundingClientRect().top-before);
    }
    window.RadioPlayer.queueChanged(source);
}
let lastScroll=window.scrollY;
window.addEventListener('scroll',()=>{
    const up=window.scrollY<lastScroll; lastScroll=window.scrollY;
    if (!up || !feed || feed.firstPage<=1 || feed.newer || $('podcast-panel').hidden || $('episode-panel').hidden) return;
    if ($('episodes').getBoundingClientRect().top >= $('episode-header').getBoundingClientRect().bottom-40)
        feed.loadNewer().catch(()=>{});
},{passive:true});
function updateShuffle() {
    const inPodcasts=!$('podcast-panel').hidden;
    window.RadioPlayer.setIdlePodcast(inPodcasts,!$('episode-panel').hidden ? show?.name : '');
    $('pod-mode').hidden=!window.RadioPlayer.episodeId;
}
function showFeed(source){
 feed=source;
 showLink(source.show);
 $('archive-newest').hidden=source.firstPage<=1;
 $('feed-status').textContent=source.savedOnly?'Se muestran los episodios que tienes guardados de este podcast.':source.stale?'La fuente no responde. Mostramos la última lista guardada.':'';
 render();
 if(source.hasOlder && source.episodes.length<limit) fillPage(source,filterVersion);
}
document.addEventListener('visibilitychange',()=>{if(!document.hidden) requestAnimationFrame(nearEnd)});
function showLink(podcast) {
 const link = $('show-web');
 link.hidden=!podcast.web;
 if (link.hidden) {link.removeAttribute('href'); return;}
 link.href = podcast.web;
 link.textContent = podcast.web === podcast.feed ? 'RSS del editor' : 'Web del podcast';
}
async function locateEpisode(podcast,target,source,active,abort) {
    const initial=source, visited=new Set(), heads=new Set(), pending=[];
    for (let page=source.firstPage;page<=source.page;page++) visited.add(page);
    function consider(page) {
        if (page<1 || page>5000 || visited.has(page)) return;
        visited.add(page); pending.push(page);
    }
    while (active()) {
        const episode=source.episodes.find(e=>e.id===target.id);
        if (episode) return {feed:source,episode};
        if (podcast.id!=='mrr-radio') break;
        const first=source.episodes[0]?.id;
        if (!first || !heads.has(first)) {
            if (first) heads.add(first);
            const dates=source.episodes.map(e=>e.publishedAt).filter(Number.isFinite);
            const stamp=target.publishedAt, undated=!Number.isFinite(stamp) || !dates.length;
            if (undated || stamp>=Math.max(...dates)) consider(source.firstPage-1);
            if (source.hasOlder && (undated || stamp<=Math.min(...dates))) consider(source.page+1);
        }
        if (!pending.length) break;
        const next=pending.shift();
        source=makeFeed(podcast,next,await fetchEpisodes(podcast,next,abort));
    }
    if (!active()) throw new DOMException('Navegación cancelada','AbortError');
    return {feed:initial,episode:null};
}
let retryTarget=null;
async function open(podcast,target=null,fromDetail=false){
    if (!podcast) return;
    if (RPPrivacy.blocked(podcast) && !(target && RadioDownloads.has(target.id))) {
        const previous=++request;
        controller?.abort();
        if (!await RPPrivacy.review() || previous!==request || RPPrivacy.blocked(podcast)) {
            if(fromDetail && !picker.open && !$('podcast-panel').hidden) picker.showModal();
            return;
        }
    }

    returnToDetail=fromDetail;
    $('podcast-back').title=fromDetail?'Volver a la ficha del podcast':'Volver a los podcasts';
    $('podcast-back').setAttribute('aria-label',fromDetail?'Volver a la ficha del podcast':'Volver a los podcasts');
    const existing=feed, playing=window.RadioPlayer.feed;
    const token=++request;
    controller?.abort(); controller=new AbortController();
    const abort=controller;
    show=podcast; feed=null; limit=20; retryTarget=target;
    resetRows(); sentinel.hidden=true; $('archive-newest').hidden=true;
    $('pod-library').hidden=true; $('episode-panel').hidden=false;
    $('show-title').textContent=podcast.name; $('show-title').title=podcast.name; showLink(podcast);
    $('episode-search').value=''; $('episode-count').textContent='';
    $('feed-status').textContent='Cargando episodios…'; $('feed-retry').hidden=true;
    $('show-title').focus({preventScroll:true}); $('episode-panel').scrollIntoView({block:'start'});
    updateShuffle();
    const active=()=>token===request;
    try {
        const saved=target && [...RadioDownloads.episodes(),...RadioEpisodeActions.favorites(),...(playing?.playlist ? playing.episodes : [])].filter(e=>e.show?.id===podcast.id);
        const local=saved && saved.some(e=>e.id===target.id) ? makeFeed(podcast,1,{show:saved[0].show,episodes:saved,savedOnly:true}) : null;
        let source=target && [existing,playing].find(f=>f?.show.id===podcast.id && f.episodes.some(e=>e.id===target.id));
        if (!source) {
            const page=podcast.id==='mrr-radio' && target?.page ? target.page : 1;
            try {source=makeFeed(podcast,page,await fetchEpisodes(podcast,page,abort));}
            catch(error){if(!local || !active()) throw error;source=local;}
        }
        let episode=null;
        if (target) {
            const result=await locateEpisode(podcast,target,source,active,abort);
            source=result.feed; episode=result.episode;
            if(!episode && local){source=local;episode=source.episodes.find(e=>e.id===target.id);}
            if (episode) {
                const index=source.episodes.findIndex(e=>e.id===episode.id);
                limit=Math.max(limit,Math.ceil((index+1)/20)*20);
            }
        }
        if (!active()) return;
        showFeed(source);
        if (!source.savedOnly && !$('podcast-panel').hidden) window.RadioPodcastLibrary?.opened(podcast.id);
        if (!target) return;
        if (!episode) {
            $('feed-status').textContent='El episodio ya no figura en el archivo del editor.';
            return;
        }
        requestAnimationFrame(()=>{
            if (!active() || $('podcast-panel').hidden) return;
            const row=visibleRows.get(episode.id);
            if (!row) return;
            row.querySelector('.episode-title').focus({preventScroll:true});
            const header=$('episode-header').getBoundingClientRect().height;
            const available=$('playback-dock').getBoundingClientRect().top-header;
            const rowRect=row.getBoundingClientRect();
            const top=header+Math.max(4,(available-rowRect.height)/2);
            window.scrollBy({top:rowRect.top-top,behavior:'instant'});
        });
    } catch (error) {
        if (!active()) return;
        $('feed-status').textContent=error.name==='AbortError'?'La fuente tarda demasiado. Reintenta o abre su web.':error.message;
        $('feed-retry').hidden=false;
    }
}
window.RadioPodcasts={episodeRow,syncEpisodeButtons,
    acceptSubscriptions(data){return !saving&&acceptSubscriptions(data);},
    homeShows(){return selected.map(id=>programs.get(id)).filter(Boolean);},
    homeLatest(podcast){if(!selected.includes(podcast.id))return Promise.reject(new Error('Podcast no suscrito.'));return fetchEpisodes(podcast,1);},
    async homeResume(){if(window.RadioPlayer.resumeHome())return true;await offerLastEpisode();return window.RadioPlayer.resumeHome();},
    homeDiscover(podcast){window.RadioNavigation.show('podcasts');$('pod-add').click();if(picker.open)openDetail(podcast,$('pod-add'));},
    reveal(podcast,episode){
    window.RadioNavigation.show('podcasts',{openEpisode:true});
    open(programs.get(podcast.id) || podcast,episode);
}};
$('sn-stats-podcast').addEventListener('click',()=>{if(show)window.SnStats?.open(show.id);});
$('archive-newest').onclick=()=>open(show,null,returnToDetail);
function closeEpisodes(){
 request++;feed=null;resetRows();sentinel.hidden=true;controller?.abort();
 $('episode-panel').hidden=true;$('pod-library').hidden=false;updateShuffle();
 returnToDetail=false;
}
$('podcast-back').onclick=()=>{
 const reopenDetail=returnToDetail;
 closeEpisodes();
 if (reopenDetail) {
    picker.showModal(); paintDetail(); $('pi-detail-title').focus({preventScroll:true}); return;
 }
 const card=[...collection.children].find(item=>item.dataset.id===show.id);
 card?.querySelector('.station-play')?.focus({preventScroll:true});
 card?.scrollIntoView({block:'nearest'});
};
$('feed-retry').onclick=()=>open(show,retryTarget,returnToDetail);
document.addEventListener('sn-podcast-tools-change',()=>{filterCollection();if(feed&&!$('episode-panel').hidden)render();});
$('sn-episode-filter').onchange=()=>{limit=20;resetRows();render();if(feed?.hasOlder&&matchingEpisodes(feed).length<limit)fillPage(feed,filterVersion);};
$('sn-episode-more').onclick=()=>{if(feed&&!expanding){limit=Math.max(limit,matchingEpisodes(feed).length+20);fillPage(feed,filterVersion);}};
$('episode-search').oninput=()=>{
    limit=20; resetRows(); render();
    $('episode-panel').scrollIntoView({block:'start',behavior:'instant'});
    if (feed?.hasOlder && matchingEpisodes(feed).length<limit) fillPage(feed,filterVersion);
};
async function appendOlder(source){
 const data=await fetchEpisodes(source.show,source.page+1);
 const added=appendUnique(source.episodes,data.episodes);
 source.page++;
 source.hasOlder=!!data.has_more && added>0 && source.page<5000;
 window.RadioPlayer.queueChanged(source);
}
function loadOlder(source){
 if(!source.hasOlder)return Promise.resolve();
 if(!source.pending)source.pending=appendOlder(source).finally(()=>{source.pending=null});
 return source.pending;
}
async function offerLastEpisode() {
    const mark = window.RadioPlayer.bookmark;
    if (!mark || mark.finished) return;
    const selection=window.RadioPlayer.selectionVersion;
    const subscribed=selected.includes(mark.show) && programs.has(mark.show);
    await RadioDownloads.ready;
    if (window.RadioPlayer.selectionVersion!==selection || window.RadioPlayer.bookmark!==mark) return;
    let saved=RadioDownloads.episodes().find(e=>e.id===mark.episode && e.show.id===mark.show);
    if (!subscribed && !mark.list && !saved) {
        try {await RadioEpisodeActions.fetchFavorites();} catch {}
        saved=RadioEpisodeActions.favorites().find(e=>e.id===mark.episode && e.show.id===mark.show);
        if (!saved || window.RadioPlayer.selectionVersion!==selection) return;
    }
    const podcast = programs.get(mark.show) || saved?.show || {id:mark.show,name:mark.showName || 'Mi lista',short:'♪',color:'#365245',logo:'',web:''};
    const page = podcast.id === 'mrr-radio' ? mark.page : 1;
    let hint = null, loading = null;
    function loadHint() {
        if (!loading) loading = fetchEpisodes(podcast, page)
            .then(data => hint = makeFeed(podcast, page, data)).finally(() => {loading = null});
        return loading;
    }
    function match(source) {
        if (source?.show.id !== podcast.id) return null;
        const episode = source.episodes.find(e => e.id === mark.episode);
        if (!episode) return null;
        if (!episode.url || episode.restricted) throw new Error('El editor ya no ofrece este audio en el feed.');
        return {feed:source, episode};
    }
    async function locate(stillSelected) {
        const result=await locateEpisode(podcast,{id:mark.episode,publishedAt:mark.publishedAt},hint || await loadHint(),stillSelected);
        const found=match(result.feed);
        if (found) return found;
        hint=null;
        throw new Error('El episodio guardado ya no figura en el feed del editor.');
    }
    let listHint=null, loadingList=null;
    function loadList() {
        if (!loadingList) loadingList=window.RadioPodcastLibrary.resume(mark)
            .then(result=>listHint=result).finally(()=>{loadingList=null});
        return loadingList;
    }
    function fromShow(stillSelected) {
        const local=saved && {episode:saved,feed:makeFeed(saved.show,1,{episodes:[saved],savedOnly:true})};
        if (!subscribed || !navigator.onLine || RPPrivacy.blocked(podcast)) {
            if (local) return local;
            if (!subscribed) throw new Error('El episodio ya no está en tu colección.');
        }
        return match(feed) || match(hint) || locate(stillSelected).catch(error=>{if(local) return local;throw error;});
    }
    window.RadioPlayer.offerResume(podcast,mark,stillSelected=>{
        if (!mark.list) return fromShow(stillSelected);
        return listHint || loadList().then(result=>result || fromShow(stillSelected));
    });
}
document.addEventListener('rp-revoked',()=>{
    visiblePreviews.clear();
    if (show && RPPrivacy.blocked(show) && !$('episode-panel').hidden) closeEpisodes();
});
offerLastEpisode();
// Keep content visible above the player at any mobile text size.
if ('ResizeObserver' in window) new ResizeObserver(([entry])=>{
    document.documentElement.style.setProperty('--episode-header-height',entry.target.getBoundingClientRect().height+'px');
}).observe($('episode-header'));
})();
