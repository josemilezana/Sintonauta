'use strict';
window.RadioPodcastFilterControls = function () {
    const $ = id => document.getElementById(id);
    const languages = new Map([
        ['es','Español'], ['en','Inglés'], ['de','Alemán'], ['fr','Francés'], ['it','Italiano'],
        ['pt','Portugués'], ['ca','Catalán'], ['gl','Gallego'], ['eu','Euskera']
    ]);
    const otherLabel = 'Otros idiomas disponibles';
    const languageNames = typeof Intl.DisplayNames === 'function' ? new Intl.DisplayNames(['es'], {type:'language'}) : null;
    const collator = new Intl.Collator('es', {sensitivity:'base'});
    const taxonomy = JSON.parse($('pi-taxonomy').textContent);
    const subjects = new Map(taxonomy.map(([id,,label,parent])=>[id,{id,label,parent}]));
    const buttons = new Map();
    const glyphs = {
        1:'arts',9:'business',16:'comedy',17:'interviews',20:'education',26:'fiction',28:'history',
        29:'health',36:'kids',42:'leisure',53:'music',54:'comments',55:'news',57:'tickets',58:'civic',
        65:'religion',67:'science',77:'society',86:'sports',102:'tech',103:'search',104:'tv',107:'reviews'
    };
    let chosen = new Set();
    let openPicker = null;

    function icon(name, size=18) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class','pi-icon');
        svg.setAttribute('aria-hidden','true');
        svg.setAttribute('focusable','false');
        svg.setAttribute('width',String(size));
        svg.setAttribute('height',String(size));
        const shape = document.createElementNS(ns,'use');
        shape.setAttribute('href','assets/podcast-filter-icons.svg?v=0.9.2#'+name);
        svg.append(shape);
        return svg;
    }

    function langName(code) {
        if (languages.has(code)) return languages.get(code);
        if (code==='other') return otherLabel;
        let name;
        try { name = languageNames?.of(code); } catch { /* A future tag can be unknown to this browser. */ }
        return name ? name[0].toLocaleUpperCase('es') + name.slice(1) : code;
    }

    function flag(code) {
        if (!languages.has(code)) return icon('globe',17);
        const el = document.createElement('span');
        el.className='pi-flag pi-flag-'+code;
        el.setAttribute('aria-hidden','true');
        return el;
    }

    function makePicker(key) {
        const root = $('pi-'+key+'-field');
        const trigger = $('pi-'+key);
        const label = $('pi-'+key+'-value');
        const menu = $('pi-'+key+'-menu');
        const language = key==='lang';
        let entries = new Map(), cursor = -1, prefix = '', typedAt = 0;

        function labelParts(value, text) {
            return language ? [flag(value),document.createTextNode(text)] : [document.createTextNode(text)];
        }
        function setValue(value) {
            trigger.value = value || '';
            const text = entries.get(trigger.value) ?? trigger.value;
            label.replaceChildren(...labelParts(trigger.value, text));
            for (const opt of menu.children) opt.setAttribute('aria-selected',String(opt.dataset.value===trigger.value));
        }
        function populate(items) {
            close();
            entries = new Map(items);
            menu.replaceChildren();
            for (const [value,text] of entries) {
                const opt=document.createElement('li');
                opt.id = menu.id+'-'+menu.children.length;
                opt.dataset.value = value;
                opt.setAttribute('role','option');
                const name=document.createElement('span');
                name.className='pi-option-name';
                name.append(...labelParts(value,text));
                opt.append(name,icon('check',15));
                if (value==='other' || (!language && value==='RTVE Play')) opt.classList.add('pi-menu-divider');
                menu.append(opt);
            }
            setValue(trigger.value);
        }
        function position() {
            const box = trigger.getBoundingClientRect();
            const body = root.closest('.directory-body').getBoundingClientRect();
            const below = Math.min(body.bottom,window.innerHeight) - box.bottom - 6;
            const above = box.top - Math.max(body.top,$('pod-find-form').getBoundingClientRect().bottom,0) - 6;
            const up = below < 160 && above > below;
            menu.classList.toggle('pi-menu-up',up);
            menu.style.maxHeight = Math.max(42,Math.min(390,up ? above : below))+'px';
        }
        function point(index) {
            const option = menu.children[index];
            if (!option) return;
            menu.children[cursor]?.classList.remove('pi-pointed');
            cursor=index;
            option.classList.add('pi-pointed');
            menu.setAttribute('aria-activedescendant',option.id);
            if (option.offsetTop < menu.scrollTop) menu.scrollTop=option.offsetTop;
            else if (option.offsetTop+option.offsetHeight > menu.scrollTop+menu.clientHeight)
                menu.scrollTop=option.offsetTop+option.offsetHeight-menu.clientHeight;
        }
        function close(returnFocus=false) {
            if (menu.hidden) return;
            menu.hidden=true;
            trigger.setAttribute('aria-expanded','false');
            menu.removeAttribute('aria-activedescendant');
            menu.children[cursor]?.classList.remove('pi-pointed');
            cursor=-1; prefix='';
            openPicker=null;
            if (returnFocus) trigger.focus({preventScroll:true});
        }
        const picker={root, close, position, populate, setValue};
        function open() {
            openPicker?.close();
            openPicker=picker;
            menu.hidden=false;
            trigger.setAttribute('aria-expanded','true');
            position();
            menu.focus({preventScroll:true});
            const selected=[...entries.keys()].indexOf(trigger.value);
            point(Math.max(0,selected));
        }
        function choose(option) {
            const changed = option && option.dataset.value!==trigger.value;
            if (changed) setValue(option.dataset.value);
            close(true);
            if (changed) trigger.dispatchEvent(new Event('change',{bubbles:true}));
        }
        trigger.onclick=()=>menu.hidden ? open() : close();
        trigger.onkeydown=event=>{
            if (event.key==='ArrowDown' || event.key==='ArrowUp') {event.preventDefault();open();}
        };
        menu.onclick=event=>{const opt=event.target.closest('[role="option"]');if (opt) choose(opt);};
        menu.onkeydown=event=>{
            const n=menu.children.length;
            switch (event.key) {
                case 'ArrowDown': point((cursor+1)%n); break;
                case 'ArrowUp': point((cursor+n-1)%n); break;
                case 'Home': point(0); break;
                case 'End': point(n-1); break;
                case 'Enter': case ' ': choose(menu.children[cursor]); break;
                case 'Escape': close(true); event.stopPropagation(); break;
                case 'Tab': return;
                default: {
                    if (event.key.length!==1 || event.ctrlKey || event.altKey || event.metaKey) return;
                    const now=Date.now();
                    prefix=(now-typedAt<650 ? prefix : '')+event.key;
                    typedAt=now;
                    const index=[...entries.values()].findIndex(name=>collator.compare(name.slice(0,prefix.length),prefix)===0);
                    if (index!==-1) point(index);
                }
            }
            event.preventDefault();
        };
        return picker;
    }

    const languagePicker=makePicker('lang'), hostPicker=makePicker('host');
    const closeOutside=event=>{if (openPicker && !openPicker.root.contains(event.target)) openPicker.close();};
    document.addEventListener('pointerdown',closeOutside);
    document.addEventListener('focusin',closeOutside);
    $('pod-picker').querySelector('.directory-body').addEventListener('scroll',event=>{if (openPicker && !openPicker.root.contains(event.target)) openPicker.position();},{capture:true,passive:true});
    window.addEventListener('resize',()=>openPicker?.position());

    function categoryRoots(ids) {
        const roots = new Set();
        for (let id of ids) {
            while (subjects.get(id)?.parent) id=subjects.get(id).parent;
            roots.add(id);
        }
        return [...roots].sort((a,b)=>a-b);
    }

    function showCategories() {
        for (const [id,button] of buttons) button.setAttribute('aria-pressed',String(chosen.has(id)));
    }

    function categoryOptions(items) {
        subjects.clear();
        for (const [id,,label,parent] of taxonomy) subjects.set(id,{id,label,parent});
        for (const cat of items) subjects.set(cat.id,cat);
        const roots=[...subjects.values()].filter(cat=>!cat.parent).sort((a,b)=>collator.compare(a.label,b.label));
        const grid=$('pi-categories');
        if (roots.length===buttons.size && roots.every(cat=>buttons.get(cat.id)?.textContent===cat.label)) return;
        buttons.clear();
        grid.replaceChildren();
        for (const cat of roots) {
            const button=document.createElement('button');
            button.type='button'; button.className='pi-subject'; button.dataset.category=String(cat.id);
            button.append(icon(glyphs[cat.id] || 'tag',16),icon('check',16),document.createTextNode(cat.label));
            button.onclick=()=>{
                if (chosen.has(cat.id)) chosen.delete(cat.id); else chosen.add(cat.id);
                showCategories();
                button.dispatchEvent(new Event('change',{bubbles:true}));
            };
            buttons.set(cat.id,button);
            grid.append(button);
        }
        showCategories();
    }

    return {
        langName, categoryRoots,
        filterLanguage:code=>code && !languages.has(code) ? 'other' : code,
        categoryName:id=>subjects.get(id)?.label || 'Categoría '+id,
        categories:()=>[...chosen].sort((a,b)=>a-b),
        close(){openPicker?.close();},
        start(state) {
            languagePicker.populate([['','Todos'],...languages,['other',otherLabel]]);
            hostPicker.populate([['','Cargando…'],...(state.host?[[state.host,state.host]]:[])]);
            $('pi-host').disabled=true;
            categoryOptions([]);
        },
        setup(data, state) {
            const hosts=new Set(Object.keys(data.hosts));
            if (state.host) hosts.add(state.host);
            const pinned=['iVoox','RTVE Play'].filter(name=>hosts.delete(name));
            const rest=[...hosts].sort(collator.compare);
            hostPicker.populate([['','Todas'],...[...pinned,...rest].map(name=>[name,name])]);
            $('pi-host').disabled=false;
            categoryOptions(data.categories);
        },
        display(state) {
            languagePicker.setValue(state.lang || '');
            hostPicker.setValue(state.host || '');
            chosen=new Set(state.cats || []);
            showCategories();
        }
    };
};
