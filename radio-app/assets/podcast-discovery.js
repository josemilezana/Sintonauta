'use strict';
window.RadioDiscovery = function (search) {
    const $ = id => document.getElementById(id);
    const state = JSON.parse($('pi-preferences').textContent);
    const facets = RadioPodcastFilterControls();
    // Una preferencia antigua de idioma secundario pertenece ahora al grupo conjunto.
    if (state.lang) state.lang = facets.filterLanguage(state.lang);
    if (state.cats) state.cats=facets.categoryRoots(state.cats);
    let saveTimer;
    let known = '', available = null, collection = '', seed = null;
    let prepared = false;
    let pending = null, writing = false;
    const presets = [
        ['active','Podcasts activos','Últimos 7 días'], ['new','Nuevos podcasts','Episodio más antiguo indexado en los últimos 90 días'],
        ['large','Grandes catálogos','Más de 500 episodios'], ['veterans','Podcasts veteranos','Más de 5 años y actividad en 90 días'],
        ['archive','Joyas del archivo','Más de un año sin publicar y 50 episodios o más'],
        ['themes','Explorar por temática','Elegir categorías'], ['surprise','Sorpréndeme','Selección aleatoria con tus filtros']
    ];
    const panel = $('pi-panel');
    const num = n => Number(n).toLocaleString('es-ES');
    function setup(data) {
        facets.setup(data,state);
        const controls={author:'author',recent:'newest',age:'oldest',count:'episodes',explicit:'explicit',kind:'kind'};
        for (const [id,field] of Object.entries(controls)) $('pi-'+id).closest('label').hidden=!data.coverage[field];
        $('pi-other').hidden=!Object.values(controls).some(field=>data.coverage[field]);
        for (const opt of $('pi-sort').options) {
            const field={newest:'newest',oldestLast:'newest',most:'episodes',least:'episodes',newShows:'oldest',veteran:'oldest'}[opt.value];
            opt.disabled=opt.value==='shuffle' || (!!field && !data.coverage[field]);
        }
        for (const button of $('pi-collections').querySelectorAll('button')) {
            const need={active:['newest'],new:['oldest'],large:['episodes'],veterans:['oldest','newest'],archive:['newest','episodes'],themes:['category'],surprise:[]};
            button.disabled=need[button.dataset.collection].some(key=>!data.coverage[key]);
        }
    }
    function display() {
        facets.display(state);
        for (const key of ['recent','age','author','explicit','kind']) $('pi-'+key).value=state[key] ?? '';
        const select=$('pi-count');
        select.value=state.min==null && state.max==null ? '' :
            state.max==null && [...select.options].some(o=>o.value===String(state.min)) ? String(state.min) : 'custom';
        $('pi-min').value=state.min ?? ''; $('pi-max').value=state.max ?? '';
        updateRange();
        rangeError('');
    }
    function showDiscover(open) {
        $('pi-collections').hidden=!open;
        $('pi-discover').setAttribute('aria-expanded',String(open));
    }
    function refresh() { seed=null; paint(); search(); }
    function changed() {
        clearTimeout(saveTimer);
        saveTimer=setTimeout(save,250);
        refresh();
    }
    async function save() {
        clearTimeout(saveTimer); saveTimer=null;
        pending=JSON.stringify(state);
        if (writing) return;
        writing=true;
        const status=$('pi-pref-status');
        while (pending!==null) {
            const filters=pending; pending=null;
            try {
                const body=new URLSearchParams({filters,csrf:$('directory-dialog').dataset.csrf});
                const res=await fetch('index.php?account=pi_preferences',{method:'POST',body,keepalive:true});
                const reply=await res.json();
                if (!res.ok || !reply.saved) throw new Error();
                status.replaceChildren();
            } catch {
                if (pending!==null) continue;
                const again=document.createElement('button'); again.type='button'; again.className='quiet'; again.textContent='Reintentar';
                again.onclick=save; status.replaceChildren('No se han guardado tus preferencias. ',again);
            }
        }
        writing=false;
    }
    function flushSave() { if (saveTimer!=null) save(); }
    window.addEventListener('pagehide',flushSave);
    document.addEventListener('visibilitychange',()=>{if (document.hidden) flushSave();});

    function selectionText(key,value) {
        const opt=[...$('pi-'+key).options].find(o=>o.value===value);
        return opt?.textContent || value;
    }
    function chip(text,remove) {
        const b=document.createElement('button'); b.type='button'; b.textContent=text+' ×';
        b.setAttribute('aria-label','Quitar '+text);
        b.onclick=()=>{
            const chips=$('pi-chips'), index=[...chips.children].indexOf(b);
            remove();
            (chips.children[index] || chips.lastElementChild || $('pi-sort')).focus({preventScroll:true});
        };
        $('pi-chips').append(b);
    }
    function paint() {
        panel.hidden=available===false;
        $('pi-toolbar').hidden=$('pi-jump').hidden=!available;
        if (panel.hidden) {facets.close();showDiscover(false);}
        const chips=$('pi-chips'); chips.replaceChildren();
        if (!panel.hidden) {
            const remove=(...keys)=>{keys.forEach(k=>delete state[k]); display(); changed();};
            if (collection) chip(presets.find(p=>p[0]===collection)[1],()=>{collection='';refresh();});
            if (state.lang) chip(facets.langName(state.lang),()=>remove('lang'));
            if (state.host) chip(state.host,()=>remove('host'));
            for (const id of state.cats || []) chip(facets.categoryName(id),()=>{
                state.cats=state.cats.filter(c=>c!==id); if (!state.cats.length) delete state.cats;
                display(); changed();
            });
            for (const key of ['recent','age','explicit','kind']) if (state[key]) chip(selectionText(key,state[key]),()=>remove(key));
            if (state.min!=null || state.max!=null) {
                const label=state.min!=null && state.max!=null ? num(state.min)+'–'+num(state.max) :
                    state.min!=null ? '≥ '+num(state.min) : '≤ '+num(state.max);
                chip(label+' episodios',()=>remove('min','max'));
            }
            if (state.author) chip('Autor · '+state.author,()=>remove('author'));
        }
        chips.hidden=!chips.childElementCount;
        $('pi-reset').disabled=!chips.childElementCount;
        const nOther=['recent','age','author','explicit','kind'].filter(key=>state[key]).length+
            Number(state.min!=null || state.max!=null);
        const otherCount=$('pi-other-count');
        otherCount.textContent=String(nOther); otherCount.hidden=!nOther;
        $('pi-sort').value=collection==='surprise'?'shuffle':(state.sort || 'relevance');
        const why=$('pi-relevance'), top=$('pi-ivoox-top');
        why.hidden=!available || $('pi-sort').value!=='relevance' || !!collection;
        top.hidden=!available || state.host!=='iVoox';
        $('pi-ranking').hidden=why.hidden && top.hidden;
        // Selecting another sort exits the random collection and keeps the remaining filters.
        if (collection==='surprise') {
            const repeat=document.createElement('button'); repeat.type='button'; repeat.textContent='Otra selección';
            repeat.onclick=refresh; chips.append(repeat);
        }
    }
    for (const [id,name,detail] of presets) {
        const btn=document.createElement('button'), small=document.createElement('small');
        btn.type='button'; btn.className='quiet'; btn.dataset.collection=id; small.textContent=detail; btn.append(name,small);
        btn.onclick=()=>{
            showDiscover(false);
            if (id==='themes') {goToFilters();return;}
            collection=id; refresh();
        };
        $('pi-collections').append(btn);
    }
    $('pi-discover').onclick=()=>showDiscover($('pi-collections').hidden);
    function goToFilters() {
        $('pi-filter-column').scrollTop=$('pod-picker').querySelector('.directory-body').scrollTop=0;
        $('pi-subject-title').focus({preventScroll:true});
    }
    function updateRange() {
        const hidden=$('pi-count').closest('label').hidden || $('pi-count').value!=='custom';
        $('pi-range').hidden=hidden;
        $('pi-min').disabled=$('pi-max').disabled=hidden;
    }
    function rangeError(message) {
        const error=$('pi-range-error');
        error.textContent=message;
        error.hidden=!message;
        for (const id of ['pi-min','pi-max']) $(id).setAttribute('aria-invalid',String(!!message));
    }
    function updateCount() {
        const value=$('pi-count').value;
        updateRange();
        let min=null, max=null;
        if (value==='custom') {
            const low=$('pi-min'), high=$('pi-max');
            min=low.value==='' ? null : low.valueAsNumber;
            max=high.value==='' ? null : high.valueAsNumber;
            if (!low.validity.valid || !high.validity.valid) {
                rangeError('Introduce números enteros entre 0 y 2.147.483.647.'); return;
            }
            if (min!==null && max!==null && min>max) {
                rangeError('El máximo debe ser igual o mayor que el mínimo.'); return;
            }
        } else {
            if (value!=='') min=Number(value);
            $('pi-min').value=min ?? ''; $('pi-max').value='';
        }
        rangeError('');
        if ((state.min ?? null)===min && (state.max ?? null)===max) return;
        if (min===null) delete state.min; else state.min=min;
        if (max===null) delete state.max; else state.max=max;
        changed();
    }
    function setFilter(key,value) {
        if ((state[key] ?? '')===value) return;
        if (value==='') delete state[key]; else state[key]=value;
        changed();
    }
    panel.addEventListener('change',event=>{
        const el=event.target;
        if (el.matches('.pi-subject')) {
            const cats=facets.categories();
            if (cats.length) state.cats=cats; else delete state.cats;
            changed();
        } else if (el.id==='pi-count') {
            if (el.value==='custom') {updateRange(); return;}
            updateCount();
        } else if (['pi-lang','pi-host','pi-recent','pi-age','pi-explicit','pi-kind'].includes(el.id)) {
            setFilter(el.id.slice(3),el.value);
        }
    });
    $('pi-min').oninput=$('pi-max').oninput=updateCount;
    $('pi-author').oninput=()=>setFilter('author',$('pi-author').value.trim());
    panel.onsubmit=event=>event.preventDefault();
    $('pi-sort').onchange=()=>{
        if (collection==='surprise') collection='';
        if ($('pi-sort').value==='relevance') delete state.sort; else state.sort=$('pi-sort').value;
        changed();
    };
    $('pi-reset').onclick=()=>{
        for (const key of Object.keys(state)) if (key!=='sort') delete state[key];
        collection='';display();changed();
    };
    function cardMeta(meta={}) {
        const parts=[];
        if (meta.lang) parts.push(facets.langName(meta.lang));
        if (meta.category) parts.push(meta.category);
        if (meta.episodes!=null) parts.push(num(meta.episodes)+(meta.episodes===1?' episodio':' episodios'));
        if (meta.newest) {
            const days=Math.max(0,Math.floor((Date.now()/1000-meta.newest)/86400));
            const years=Math.floor(days/365.25), months=Math.floor(days/30.44);
            parts.push(years?('Hace '+years+(years===1?' año':' años')):months?('Hace '+months+(months===1?' mes':' meses')):
                days>1?'Hace '+days+' días':days===1?'Ayer':'Hoy');
        }
        return parts;
    }
    return {
        cardMeta, goToFilters,
        open() {
            if (prepared) return;
            prepared=true;
            facets.start(state);
            display();
            $('pi-other').hidden=true;
            paint();
        },
        resetSeed(){seed=null;},
        parameters(params) {
            params.set('filters',JSON.stringify(state));
            if (known) params.set('known',known);
            if (collection) params.set('collection',collection);
            if (seed!==null && collection==='surprise') params.set('seed',String(seed));
        },
        received(data) {
            const redraw=!!data.options || available!==!!data.advanced;
            if (data.options) {setup(data.options);display();known=data.revision;}
            available=!!data.advanced;
            if (collection==='surprise' && data.seed!=null) seed=data.seed;
            const stamp=$('pi-date');
            const date=new Date(data.edition?.length===10?data.edition+'T12:00:00Z':data.edition);
            let text=Number.isNaN(date.getTime())?'':(data.dateSource==='archivo'?'Fecha del archivo':'Edición del catálogo')+' · '+date.toLocaleDateString('es-ES',{timeZone:'UTC'});
            if (data.legacy) text+=' · Reconstruye el catálogo para activar los filtros y Descubrir.';
            stamp.textContent=text;stamp.hidden=!text;
            if (redraw) paint();
        },
        close(){facets.close();showDiscover(false);flushSave();}
    };
};
