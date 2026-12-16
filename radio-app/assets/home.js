(() => {
'use strict';
const $=id=>document.getElementById(id), json=id=>JSON.parse($(id).textContent), root=$('home-modules'), panel=$('home-panel'), audio=$('audio');
const account=json('account-data'), defaults=['greeting','resume','stations','news','recent','discover','stats'];
const titles={greeting:'Saludo personalizado',resume:'Continuar escuchando',stations:'Mis emisoras habituales',news:'Nuevos episodios',recent:'Escuchado recientemente',discover:'Descubrir podcasts',stats:'Mis estadísticas'};
let data=json('home-data'), draft, news=[], recommendations=[], newsMessage='', discoveryMessage='', newsBusy=false, discoveryBusy=false, newsKey='', newsFinished=0, newsRun=0, newsLimit=6, newsLast=0, discovered=false, statsPeriod=30;
const sections=new Map();
const paths={greeting:'M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M19 5l-2 2M7 17l-2 2 M12 7a5 5 0 1 0 0 10 5 5 0 1 0 0-10',resume:'M8 5v14l11-7z',stations:'M4 8l14-5M4 9h16v12H4z M7 12h6 M7 15h4 M18 15.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0',news:'M12 22h0 M9 18h6 M6 16h12l-2-3V8a4 4 0 0 0-8 0v5z M12 2v2',recent:'M3 12a9 9 0 1 0 3-6.7L3 8m0-5v5h5m4-1v6l4 2',discover:'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18 M15.5 8.5l-2 5-5 2 2-5z',stats:'M4 20h16 M6 17v-6 M12 17V4 M18 17V8',chevron:'M9 5l7 7-7 7',play:'M9 5v14l11-7z',down:'M6 9l6 6 6-6',up:'M6 15l6-6 6 6'};
function icon(id){const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg'),path=document.createElementNS(ns,'path');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('aria-hidden','true');path.setAttribute('d',paths[id]||paths.chevron);svg.append(path);return svg;}
function moduleIcon(id){const n=el('span','','sn-home-symbol');n.append(icon(id));return n;}
const countLabel=(n,singular,plural)=>`${n} ${n===1?singular:plural}`;
const el=(tag,text='',cls='')=>{const n=document.createElement(tag);n.textContent=text;if(cls)n.className=cls;return n;};
const btn=(text,action,cls='quiet')=>{const b=el('button',text,cls);b.type='button';b.onclick=action;return b;};
const note=(n,text)=>n.append(el('p',text,'sn-home-muted'));
const time=s=>{s=Math.floor(s||0);return s>=3600?`${Math.floor(s/3600)} h ${Math.floor(s/60)%60} min`:s>=60?`${Math.floor(s/60)} min`:`${s} s`;};
const shows=()=>RadioPodcasts.homeShows();
const stations=()=>RadioPlayer.homeStations();
const permitted=(p,e)=>p&&!SN.banned(p,e)&&!RPPrivacy.blocked(p,e);
const date=s=>new Date(s*1000).toLocaleDateString('es-ES',{day:'numeric',month:'short'});
function entry(list,title,sub,action,p=null,ep=null,radio=false){
 const b=btn('',action,'sn-home-entry');const img=el('img');img.alt='';img.loading='lazy';img.referrerPolicy='no-referrer';
 if(radio&&p)RPPrivacy.artwork(img,p.logo,p);
 else if(p)RPPrivacy.artwork(img,ep?.photo||ep?.image||ep?.logo||p.logo,p,ep);
 else img.src='assets/icon-192.png';
 img.onerror=()=>{img.onerror=null;img.src='assets/icon-192.png';};
 const text=el('span');text.append(el('strong',title),el('small',sub));const arrow=el('span','','sn-home-arrow');arrow.append(icon(radio?'play':'chevron'));b.append(img,text,arrow);list.append(b);return b;
}
function list(n){const l=el('div','','sn-home-list');n.append(l);return l;}
const quickLabels={resume:'Continuar',stations:'Emisoras',news:'Novedades',recent:'Historial',discover:'Descubrir',stats:'Estadísticas'};
function scrollToModule(section){const h=section.querySelector('h2');h.tabIndex=-1;h.focus({preventScroll:true});section.scrollIntoView({block:'start',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});}
function setup(){root.replaceChildren();sections.clear();for(const id of data.order||defaults){if(data.hidden.includes(id))continue;const s=el('section','','sn-home-module');s.dataset.module=id;s.id='home-module-'+id;const h=el('div','','sn-home-module-header');h.append(moduleIcon(id),el('h2',titles[id]));s.append(h);const b=el('div','','sn-home-content');s.append(b);sections.set(id,{h,b,s});root.append(s);}
 const quick=el('nav','','sn-home-quick');quick.setAttribute('aria-label','Accesos rápidos de Inicio');for(const [id,section] of sections){if(id==='greeting')continue;const b=btn('',()=>scrollToModule(section.s),'sn-home-quick-btn');b.title=titles[id];b.setAttribute('aria-label',titles[id]);b.setAttribute('aria-controls',section.s.id);b.append(moduleIcon(id),el('span',quickLabels[id]));quick.append(b);}if(quick.childElementCount){const greeting=sections.get('greeting');if(greeting)greeting.s.after(quick);else root.prepend(quick);}
 if(!sections.size)note(root,'No hay módulos visibles. Puedes activarlos en los ajustes de Inicio.');render();updateTop();}
function body(id){const s=sections.get(id);if(!s)return null;s.b.replaceChildren();return s.b;}
function daySeries(period=30){const days=[];const now=new Date();for(let i=period-1;i>=0;i--){const d=new Date(now);d.setUTCDate(d.getUTCDate()-i);const key=d.toISOString().slice(0,10),r=data.days?.[key]||{};days.push({key,radio:r.radio||0,podcast:r.podcast||0,stations:r.stations||{},podcasts:r.podcasts||{},podcast_names:r.podcast_names||{}});}return days;}
function totals(period=30){const t={radio:0,podcast:0,stations:Object.create(null),podcasts:Object.create(null),podcastNames:Object.create(null),days:0};for(const d of daySeries(period)){t.radio+=d.radio;t.podcast+=d.podcast;if(d.radio||d.podcast)t.days++;for(const [id,s] of Object.entries(d.stations))t.stations[id]=(t.stations[id]||0)+s;for(const [id,s] of Object.entries(d.podcasts))t.podcasts[id]=(t.podcasts[id]||0)+s;Object.assign(t.podcastNames,d.podcast_names);}return t;}
function clock(s){s=Math.max(0,Math.floor(s||0));const h=Math.floor(s/3600),m=Math.floor(s/60)%60;return (h?h+':':'')+String(m).padStart(2,'0')+':'+String(s%60).padStart(2,'0');}
function renderResume(){const n=body('resume');if(!n)return;const m=RadioPlayer.bookmark;if(!m||m.finished){note(n,'No tienes ningún episodio pendiente.');return;}const p=shows().find(x=>x.id===m.show);if(p&&(SN.banned(p,{id:m.episode})||(RPPrivacy.blocked(p,{id:m.episode})&&!RadioDownloads.has(m.episode)))){note(n,'El episodio pendiente no está disponible con tus permisos actuales.');return;}const row=entry(list(n),m.title,m.showName||'Podcast',async()=>{try{if(!await RadioPodcasts.homeResume())$('home-status').textContent='No se pudo recuperar el episodio. Abre Podcasts para localizarlo.';}catch{$('home-status').textContent='No se pudo continuar. Revisa el reproductor.';}},p);
 const length=RadioPlayer.homeDuration(m),pos=Math.max(0,m.position||0),known=Number.isFinite(length)&&length>0;const progress=el('div','','sn-home-resume-progress');const bar=el('progress');bar.max=known?length:1;bar.value=known?Math.min(pos,length):0;bar.setAttribute('aria-label',known?'Progreso del episodio':'Duración total no disponible');const labels=el('div','','sn-home-resume-times');labels.append(el('span',clock(pos)),el('span',known?clock(length):'Total no disponible'));progress.append(bar,labels);if(!known)progress.classList.add('unknown');row.querySelector('span:not(.sn-home-arrow)').append(progress);}
function renderHistory(){
 let n=body('stations');const t=totals(),ss=stations().filter(p=>!p.policy);
 if(n){const ranked=ss.filter(p=>t.stations[p.id]>0).sort((a,b)=>t.stations[b.id]-t.stations[a.id]).slice(0,6);if(ranked.length){const l=el('div','','sn-home-radio-grid');n.append(l);for(const p of ranked){const b=btn('',()=>RadioPlayer.homePlayStation(p.id),'sn-home-radio-tile');b.title=p.name;b.setAttribute('aria-label','Escuchar '+p.name);const img=el('img');img.alt='';img.loading='lazy';RPPrivacy.artwork(img,p.logo,p);b.append(img);l.append(b);}}else note(n,data.tracking?'Aún no hay emisoras escuchadas.':'Activa el historial para ver tus emisoras habituales.');}

 n=body('recent');if(n){const l=list(n);let shown=0;for(const r of data.recent||[]){if(shown===6)break;const p=(r.kind==='radio'?ss:shows()).find(x=>x.id===(r.kind==='radio'?r.id:r.show));if(r.kind==='radio'&&!p||r.kind==='podcast'&&!permitted(p,{id:r.id}))continue;entry(l,r.title||p.name,`${r.kind==='radio'?'Radio':r.name||p.name} · ${date(r.at)}`,()=>r.kind==='radio'?RadioPlayer.homePlayStation(r.id):RadioPodcasts.reveal(p,{id:r.id,page:r.page,publishedAt:r.publishedAt}),p,null,r.kind==='radio');shown++;}if(!shown)note(n,data.tracking?'Todavía no hay escuchas registradas.':'Activa el registro en los ajustes de Inicio para tener un historial.');if(!data.tracking)n.append(btn('Activar o configurar',()=>openSettings(true)));}
}
function renderStats(){const n=body('stats');if(!n)return;const t=totals(statsPeriod),total=t.radio+t.podcast,series=daySeries(statsPeriod);const toolbar=el('div','','sn-home-stats-toolbar');toolbar.append(el('p',data.tracking?'Registro activo · Tus datos son privados':'Registro desactivado · Solo se muestra lo ya guardado','sn-home-muted'));const period=el('div','','sn-home-period');period.setAttribute('aria-label','Periodo de estadísticas');for(const v of [7,30]){const b=btn(v+' días',()=>{statsPeriod=v;renderStats();},'sn-home-period-btn');b.setAttribute('aria-pressed',String(v===statsPeriod));period.append(b);}toolbar.append(period);n.append(toolbar);
 n.append(btn('Ver estadísticas completas',()=>window.SnStats?.open(),'quiet sn-stats-open'));
 const k=el('div','','sn-home-kpis');for(const [label,value,description] of [['Tiempo de escucha',time(total),'Radio y podcasts juntos'],['Media diaria',time(total/statsPeriod),'Incluye días sin escucha'],['Días activos',`${t.days} / ${statsPeriod}`,'Con reproducción registrada'],['Emisoras distintas',String(Object.keys(t.stations).length),'Identificadas en el periodo']]){const c=el('div','','sn-home-kpi');c.append(el('small',label),el('strong',value),el('span',description));k.append(c);}n.append(k);
 if(total){const split=el('div','','sn-home-stat-block');split.append(el('h3','Qué escuchas'));const legends=el('div','','sn-home-legend');const percent=Math.round(t.radio/total*100);for(const [name,value,pct,kind] of [['Radio',t.radio,percent,'radio'],['Podcasts',t.podcast,100-percent,'podcast']]){const a=el('div','','sn-home-legend-item');a.append(el('i','',kind),el('span',name),el('strong',time(value)+' · '+pct+' %'));legends.append(a);}const bar=el('div','','sn-home-bar');bar.setAttribute('aria-hidden','true');const a=el('i'),b=el('b');a.style.width=`${t.radio/total*100}%`;b.style.width=`${t.podcast/total*100}%`;bar.append(a,b);split.append(bar,legends);n.append(split);
 const chartBlock=el('div','','sn-home-stat-block');chartBlock.append(el('h3','Tu actividad diaria'),el('p','Minutos de reproducción por día (UTC).','sn-home-muted'));const chart=el('div','','sn-home-day-chart');chart.setAttribute('role','img');chart.setAttribute('aria-label','Actividad diaria: '+series.map(d=>`${d.key}: radio ${time(d.radio)}, podcasts ${time(d.podcast)}`).join('; '));const max=Math.max(1,...series.map(d=>d.radio+d.podcast));for(const d of series){const col=el('div','','sn-home-day-col');col.title=`${d.key} · Radio ${time(d.radio)} · Podcasts ${time(d.podcast)}`;col.setAttribute('aria-hidden','true');const stack=el('div','','sn-home-day-stack'),a=el('i'),b=el('b');a.style.height=`${d.radio/max*100}%`;b.style.height=`${d.podcast/max*100}%`;stack.append(b,a);col.append(stack);chart.append(col);}const axis=el('div','','sn-home-chart-axis');axis.append(el('span',series[0].key.slice(8)+'/'+series[0].key.slice(5,7)),el('span','Pico: '+time(max)),el('span',series[series.length-1].key.slice(8)+'/'+series[series.length-1].key.slice(5,7)));chartBlock.append(chart,axis);n.append(chartBlock);
 const ss=stations(),ps=shows();const recentNames=(kind,id)=>(data.recent||[]).find(r=>r.kind===kind&&(kind==='radio'?r.id:r.show)===id)?.name;
 function ranking(title,values,amount,other,lookup,kind){if(!amount)return;const ranked=Object.entries(values).filter(x=>x[1]>0).sort((a,b)=>b[1]-a[1]||a[0].localeCompare(b[0])).slice(0,5);const block=el('div','','sn-home-stat-block');block.append(el('h3',title));const sum=ranked.reduce((n,x)=>n+x[1],0),rest=Math.max(0,amount-sum);const rows=ranked.map(([id,seconds])=>[lookup(id),seconds]);if(rest>0)rows.push([other,rest]);const max=Math.max(1,...rows.map(x=>x[1]));for(const [name,seconds] of rows){const line=el('div','','sn-home-rank '+kind);line.append(el('span',name),el('strong',time(seconds)));const bar=el('div','','sn-home-rank-bar'),fill=el('i');fill.style.width=`${seconds/max*100}%`;bar.append(fill);line.append(bar);block.append(line);}if(kind==='podcast'&&rest>0&&Object.values(values).reduce((a,b)=>a+b,0)<amount)note(block,'Otros incluye escuchas anteriores a esta actualización, sin desglose por podcast.');n.append(block);}
 ranking('Tus emisoras más escuchadas',t.stations,t.radio,'Otras',id=>ss.find(p=>p.id===id)?.name||recentNames('radio',id)||id,'radio');
 ranking('Tus podcasts más escuchados',t.podcasts,t.podcast,'Otros',id=>ps.find(p=>p.id===id)?.name||t.podcastNames[id]||recentNames('podcast',id)||id,'podcast');
 }else note(n,data.tracking?'Aún no hay datos de escucha en este periodo. Escucha algo y vuelve en unos minutos.':'Activa el historial para ver la evolución de tu escucha, comparativas y tus emisoras habituales.');
 note(n,window.SnNativeMeterVersion===1?'Tiempo medido por el reproductor Android. Se sincroniza al recuperar la conexión o volver a la aplicación.':'Tiempo aproximado de reproducción. En esta versión del reproductor, el segundo plano puede infracontabilizarse.');if(!data.tracking)n.append(btn('Activar estadísticas',()=>openSettings(true)));}
function renderNews(){const n=body('news');if(!n)return;const available=news.filter(({p,e})=>permitted(p,e)),l=list(n);for(const {p,e} of available.slice(0,newsLimit)){entry(l,e.displayTitle||e.title,p.name+' · '+date(e.publishedAt),()=>RadioPodcasts.reveal(p,e),p,e);}if(!news.length&&!newsBusy)note(n,'No se han encontrado publicaciones disponibles todavía.');note(n,newsMessage||'Últimas publicaciones de tus suscripciones.');if(newsBusy){const progress=el('progress','','sn-home-news-progress');progress.max=Math.max(1,shows().length);progress.value=Math.min(progress.max,newsFinished);progress.setAttribute('aria-label','Suscripciones consultadas');n.append(progress);}else{const actions=el('div','','sn-home-news-actions');function control(label,symbol,action){const b=btn('',action,'sn-home-news-control');b.setAttribute('aria-label',label);b.append(icon(symbol),el('span',label));return b;}if(newsLimit>6)actions.append(control('Ver menos episodios','up',()=>{newsLimit=Math.max(6,newsLimit-6);renderNews();const next=n.querySelector('.sn-home-news-control');if(next)next.focus({preventScroll:true});sections.get('news')?.s.scrollIntoView({block:'nearest'});}));if(available.length>newsLimit)actions.append(control('Ver más episodios','down',()=>{newsLimit+=6;renderNews();n.querySelector('.sn-home-news-control:last-child')?.focus({preventScroll:true});}));if(actions.childElementCount)n.append(actions);}}
async function loadNews(reset=false){if(!sections.has('news'))return;const all=shows(),key=all.map(p=>p.id).join('|');if(newsBusy&&key===newsKey&&!reset)return;const run=++newsRun;if(newsKey!==key)newsLimit=6;newsKey=key;newsFinished=0;newsBusy=true;let next=0,ok=0,blocked=0,failed=0;const latest=new Map();news=[];function paint(){if(run!==newsRun)return;news=[...latest.values()].sort((a,b)=>b.e.publishedAt-a.e.publishedAt||a.e.id.localeCompare(b.e.id));newsFinished=ok+blocked+failed;newsMessage=all.length?`${newsFinished} de ${all.length} suscripciones revisadas · ${ok} con respuesta${blocked?' · '+blocked+' restringidas':''}${failed?' · '+failed+' sin respuesta':''}`:'No tienes podcasts suscritos.';renderNews();}paint();async function worker(){while(run===newsRun&&sections.has('news')&&next<all.length){const p=all[next++];if(!permitted(p)){blocked++;paint();continue;}try{const result=await RadioPodcasts.homeLatest(p);if(run!==newsRun)return;for(const e of (result.episodes||[]).filter(e=>e.publishedAt>0&&e.publishedAt<=Date.now()/1000&&permitted(result.show||p,e)).sort((a,b)=>b.publishedAt-a.publishedAt).slice(0,24))latest.set(p.id+'|'+e.id,{p:result.show||p,e});ok++;}catch{if(run!==newsRun)return;failed++;}paint();}}try{await Promise.all([worker(),worker()]);}finally{if(run===newsRun){newsBusy=false;newsLast=Date.now();paint();}}}
// Explore the local catalogue in bounded pages. Never alter saved search preferences.
const DISCOVERY_STEP=6, DISCOVERY_MAX_PAGES=4;
let discoveryLimit=DISCOVERY_STEP, discoverySignature='', discoveryPlan=[], discoveryStage=0,
    discoveryCursor='0', discoveryRevision='', discoveryKnown='', discoveryDone=false, discoveryLastLabel='', discoveryError='';
function discoveryContext(){
 const all=shows(), raw=json('pi-preferences')||{};
 const mode=values=>Object.entries(values.reduce((acc,v)=>{if(typeof v==='string'&&v.trim())acc[v]=(acc[v]||0)+1;return acc;},Object.create(null))).sort((a,b)=>b[1]-a[1]||a[0].localeCompare(b[0]))[0]?.[0]||'';
 const language=v=>typeof v==='string'&&(/^[a-z]{2,3}$/.test(v)||v==='other')?v:'';
 const lang=language(raw.lang)||language(mode(all.map(p=>p.meta?.lang)));
 const cats=Array.isArray(raw.cats)?[...new Set(raw.cats.filter(v=>Number.isSafeInteger(v)&&v>0&&v<=1099511637775))].slice(0,200).sort((a,b)=>a-b):[];
 const category=Array.from(mode(all.map(p=>p.meta?.category)).replace(/[\p{C}]/gu,' ').trim()).slice(0,80).join('');
 const common={explicit:'exclude',...(lang?{lang}:{})}, plan=[];
 const add=(category,filters,label)=>{const entry={category,filters,label};if(!plan.some(s=>s.category===category&&JSON.stringify(s.filters)===JSON.stringify(filters)))plan.push(entry);};
 const languageLabel=lang?' en tu idioma habitual o preferido':'';
 // 'active' in the catalogue is strictly the last seven days, not ninety.
 if(cats.length)add('',{...common,cats,recent:'90',sort:'newest'},'Según tus categorías de búsqueda');
 else if(category)add(category,{...common,recent:'90',sort:'newest'},'Relacionados con '+category);
 add('',{...common,recent:'90',sort:'newest'},'Publicados en los últimos 90 días'+languageLabel);
 add('',{...common,recent:'year',sort:'newest'},'Ampliación al último año'+languageLabel);
 add('',{...common,sort:'newest'},'Otras sugerencias del catálogo'+languageLabel);
 return {signature:JSON.stringify([all.map(p=>p.id).sort(),plan]),plan};
}
function discoveryAvailable(){const subscribed=new Set(shows().map(p=>p.id));return recommendations.filter(p=>!subscribed.has(p.id)&&permitted(p));}
function discoveryReset(context){
 recommendations=[];discoveryLimit=DISCOVERY_STEP;discoveryPlan=context.plan;discoverySignature=context.signature;
 discoveryStage=0;discoveryCursor='0';discoveryRevision='';discoveryKnown='';discoveryDone=false;
 discoveryLastLabel='';discoveryError='';discovered=false;
}
function discoveryAdvance(){discoveryStage++;discoveryCursor='0';discoveryRevision='';if(discoveryStage>=discoveryPlan.length)discoveryDone=true;}
function discoveryActive(){return !invalid&&!panel.hidden&&!document.hidden&&sections.has('discover');}
function renderDiscover(){
 const n=body('discover');if(!n)return;
 const available=discoveryAvailable(), l=list(n);
 for(const p of available.slice(0,discoveryLimit))entry(l,p.name,[p.meta?.category,p.meta?.lang].filter(Boolean).join(' · ')||'Podcast Index',()=>RadioPodcasts.homeDiscover(p),p);
 const shown=Math.min(available.length,discoveryLimit);
 if(discoveryBusy)note(n,shown?'Buscando más podcasts…':'Buscando sugerencias…');
 else if(discoveryError)note(n,discoveryError);
 else if(shown)note(n,`${shown} de ${available.length} sugerencias encontradas${!discoveryDone?' hasta ahora':''} · Última consulta: ${discoveryLastLabel||'catálogo local'}.`);
 else if(discoveryDone)note(n,'No se han encontrado podcasts nuevos compatibles con tu idioma y los permisos actuales en este catálogo.');
 else if(discovered)note(n,'Todavía no hay sugerencias en las páginas revisadas. Puedes continuar la búsqueda.');
 else note(n,'Sugerencias del catálogo local.');
 const actions=el('div','','sn-home-news-actions');
 function control(label,symbol,action){const b=btn('',action,'sn-home-news-control');b.setAttribute('aria-label',label);b.append(icon(symbol),el('span',label));return b;}
 if(discoveryLimit>DISCOVERY_STEP&&shown>DISCOVERY_STEP)actions.append(control('Ver menos podcasts','up',()=>{
  discoveryLimit=Math.max(DISCOVERY_STEP,discoveryLimit-DISCOVERY_STEP);renderDiscover();
  sections.get('discover')?.s.scrollIntoView({block:'nearest'});
  sections.get('discover')?.b.querySelector('.sn-home-news-control')?.focus({preventScroll:true});
 }));
 if(!discoveryBusy&&(available.length>discoveryLimit||(!discoveryDone&&!discoveryError&&discovered)))actions.append(control('Ver más podcasts','down',()=>{
  if(discoveryAvailable().length>=discoveryLimit)discoveryLimit+=DISCOVERY_STEP;
  if(discoveryAvailable().length<=discoveryLimit&&!discoveryDone)loadDiscover(false);else renderDiscover();
  sections.get('discover')?.b.querySelector('.sn-home-news-control:last-child')?.focus({preventScroll:true});
 }));
 if(actions.childElementCount)n.append(actions);
 if(!discoveryBusy){
  const other=el('div','','sn-home-inline-actions');
  other.append(btn('Explorar catálogo',()=>{RadioNavigation.show('podcasts');$('pod-add').click();}),btn('Actualizar sugerencias',()=>loadDiscover(true)));n.append(other);
 }
}
async function loadDiscover(reset=true){
 if(discoveryBusy||!discoveryActive())return;
 const context=discoveryContext();
 if(reset||context.signature!==discoverySignature)discoveryReset(context);
 if(discoveryDone){renderDiscover();return;}
 discoveryBusy=true;discoveryError='';renderDiscover();
 let restarted=false;
 try{
  // Fetch just enough to show the next control, not an unbounded catalogue scan.
  for(let page=0;page<DISCOVERY_MAX_PAGES&&!discoveryDone&&discoveryActive()&&discoveryAvailable().length<=discoveryLimit;page++){
   const stage=discoveryPlan[discoveryStage];
   const query=new URLSearchParams({pod_browse:'1',home_suggest:'1',scope:'podcastindex',q:'',category:stage.category,filters:JSON.stringify(stage.filters),collection:'',after:discoveryCursor,revision:discoveryRevision});
   const controller=new AbortController(), timer=setTimeout(()=>controller.abort(),25000);
   let result;
   try{
    const response=await fetch('index.php?'+query,{credentials:'same-origin',cache:'no-store',signal:controller.signal});
    if(response.status===401||response.status===403)throw Error('session');
    try{result=await response.json();}catch{throw Error('json:'+response.status);}
    if(!response.ok){
     const code=typeof result?.code==='string'?result.code:'';
     // A failed category must not prevent a simpler, language-only suggestion query.
     if((stage.category||stage.filters.cats)&&['query','filters','sqlite_query'].includes(code)){
      discoveryAdvance();continue;
     }
     throw Error('http:'+response.status+':'+code);
    }
   }finally{clearTimeout(timer);}
   if(!discoveryActive())return;
   // The catalogue can be rebuilt while paging. Never mix revisions.
   if(result.mode==='restart'||(discoveryKnown&&result.revision&&result.revision!==discoveryKnown)){
    if(restarted)throw Error('restart');
    const requested=discoveryLimit;discoveryReset(context);discoveryLimit=requested;restarted=true;continue;
   }
   if(result.mode==='missing'){discoveryError='Catálogo de Podcast Index no instalado. Comprueba el catálogo local.';discoveryDone=true;break;}
   if(result.mode!=='snapshot'||!Array.isArray(result.podcasts))throw Error('catalogue');
   // The legacy index ignores advanced filters; do not silently discard the explicit-content filter.
   if(result.advanced!==true){discoveryError='El catálogo necesita la edición v2 para generar sugerencias con filtros de idioma y contenido. Puedes explorar el catálogo manualmente.';discoveryDone=true;break;}
   if(result.homeSuggest!==true)throw Error('old-server');
   if(typeof result.revision!=='string'||!result.revision)throw Error('catalogue');
   discoveryKnown=result.revision;discoveryRevision=result.revision;discoveryLastLabel=stage.label;
   const ids=new Set([...shows().map(p=>p.id),...recommendations.map(p=>p.id)]);
   for(const p of result.podcasts){
    if(!p||typeof p.id!=='string'||!p.id||typeof p.name!=='string'||!p.name||p.directoryOnly||!Number.isSafeInteger(Number(p.entry))||Number(p.entry)<=0||ids.has(p.id)||!permitted(p))continue;
    ids.add(p.id);recommendations.push(p);
   }
   if(result.next===null||result.next===undefined||result.next==='')discoveryAdvance();
   else {
    const cursor=String(result.next);if(cursor===discoveryCursor)throw Error('cursor');discoveryCursor=cursor;
   }
  }
  discovered=true;
 }catch(e){
  const message=e.message||'', status=message.match(/^http:(\d{3}):([a-z_]*)$/), invalidJson=message.match(/^json:(\d{3})$/);
  const errors={sqlite_driver:'El PHP de MAMP no tiene PDO_SQLite habilitado.',sqlite_query:'SQLite no ha podido ejecutar la consulta. Comprueba la compatibilidad y la integridad del catálogo v2.',schema:'El esquema del catálogo no es compatible con esta consulta.',filters:'El servidor ha rechazado los filtros.',catalogue:'No se pudo abrir la copia local del catálogo. Comprueba su ruta y permisos.',query:'El servidor no pudo preparar las sugerencias.',server:'Error interno de PHP al generar sugerencias.'};
  discoveryError=message==='session'?'La sesión ha cambiado. Vuelve a iniciar sesión para consultar el catálogo.':
   message==='old-server'?'El servidor aún utiliza la consulta anterior. Recarga Sintonauta; si persiste, comprueba OPcache de MAMP.':
   e.name==='AbortError'?'La consulta de sugerencias ha superado 25 segundos.':
   status?(errors[status[2]]||'El servidor no pudo completar la consulta.')+' (HTTP '+status[1]+').':
   invalidJson?'El servidor no devolvió JSON válido (HTTP '+invalidJson[1]+'). Revisa el registro de errores PHP de MAMP.':
   message==='cursor'||message==='restart'?'El catálogo ha cambiado durante la consulta.':
   message==='catalogue'?'Respuesta del catálogo no válida.': 'No se pudo conectar con Sintonauta para consultar el catálogo.';
  discoveryError+=' Pulsa Actualizar sugerencias para reintentar.';
  discovered=false;
 }finally{
  discoveryBusy=false;
  if(discoveryDone)discoveryLimit=Math.min(discoveryLimit,Math.max(DISCOVERY_STEP,Math.ceil(discoveryAvailable().length/DISCOVERY_STEP)*DISCOVERY_STEP));
  if(discoveryActive())renderDiscover();
 }
}
document.addEventListener('visibilitychange',()=>{if(discoveryActive()&&!discovered&&!discoveryBusy&&!discoveryDone&&!discoveryError)loadDiscover(false);});
function safeRender(fn,ids){try{fn();}catch(e){for(const id of ids){const n=body(id);if(n)note(n,'No se pudo actualizar este módulo. Vuelve a abrir Inicio.');}console.warn('Sintonauta: módulo de Inicio no disponible',ids.join(','),e.name);}}
function render(){const n=body('greeting');if(n){const h=new Date().getHours();sections.get('greeting').h.querySelector('h2').textContent=(h<6||h>=21?'Buenas noches':h<13?'Buenos días':'Buenas tardes')+', '+account.name;note(n,new Date().toLocaleDateString('es-ES',{weekday:'long',day:'numeric',month:'long'}));}safeRender(renderResume,['resume']);safeRender(renderHistory,['stations','recent']);safeRender(renderStats,['stats']);safeRender(renderNews,['news']);safeRender(renderDiscover,['discover']);}
function drawSettings(){const r=$('home-order');r.replaceChildren();draft.order.forEach((id,i)=>{const row=el('div','','sn-home-order-row'),lab=el('label'),c=el('input');row.draggable=true;row.ondragstart=e=>e.dataTransfer.setData('text/plain',id);row.ondragover=e=>e.preventDefault();row.ondrop=e=>{e.preventDefault();const from=draft.order.indexOf(e.dataTransfer.getData('text/plain'));if(from<0||from===i)return;const [m]=draft.order.splice(from,1);draft.order.splice(i,0,m);drawSettings();};c.type='checkbox';c.checked=!draft.hidden.includes(id);c.onchange=()=>{draft.hidden=draft.hidden.filter(x=>x!==id);if(!c.checked)draft.hidden.push(id);};lab.append(c,el('span',titles[id]));const move=delta=>{const j=i+delta;[draft.order[i],draft.order[j]]=[draft.order[j],draft.order[i]];drawSettings();};const up=btn('↑',()=>move(-1)),down=btn('↓',()=>move(1));up.disabled=i===0;down.disabled=i===draft.order.length-1;up.setAttribute('aria-label','Subir '+titles[id]);down.setAttribute('aria-label','Bajar '+titles[id]);row.append(lab,up,down);r.append(row);});}
function openSettings(suggest=false){draft={order:[...data.order],hidden:[...data.hidden],tracking:data.tracking||data.tracking_changed==null||suggest===true};$('home-tracking').checked=draft.tracking;$('home-settings-status').textContent='';drawSettings();$('home-settings').showModal();}
async function api(fields,keepalive=false){const res=await fetch('index.php?account=home',{method:'POST',credentials:'same-origin',body:new URLSearchParams({...fields,csrf:$('directory-dialog').dataset.csrf}),keepalive});const d=await res.json();if(!res.ok)throw Error(d.error||'No se pudo guardar.');return d;}
$('home-logout').onclick=()=>{
 if(!window.confirm('¿Cerrar sesión en Sintonauta?'))return;
 const form=$('logout-form');if(!form)return;
 form.requestSubmit();
};
$('home-customize').onclick=openSettings;$('home-reset').onclick=()=>{draft.order=[...defaults];draft.hidden=[];drawSettings();};$('home-cancel').onclick=()=>$('home-settings').close();$('home-save').onclick=async()=>{const b=$('home-save');draft.tracking=$('home-tracking').checked;
 if(draft.tracking&&!data.tracking&&!window.confirm('¿Activar el historial y las estadísticas de escucha? El detalle se guardará hasta 30 días. Solo si lo eliges expresamente podrás conservar los totales diarios durante más tiempo. Puedes desactivar el registro o borrarlo cuando quieras.'))return;
 b.disabled=true;try{revision++;await flush();const next=await api({operation:'settings',settings:JSON.stringify(draft)});if(next.epoch!==data.epoch){pending=[];acc=null;previous=null;nativeReset();}revision++;data=next;document.dispatchEvent(new CustomEvent('sn-home-tracking',{detail:data.tracking}));$('home-settings').close();setup();activate();}catch(e){$('home-settings-status').textContent=e.message;}finally{b.disabled=false;}};
let revision=0;
function accept(next){const layout=JSON.stringify([next.order,next.hidden])!==JSON.stringify([data.order,data.hidden]);if(next.epoch!==data.epoch){pending=[];acc=null;previous=null;nativeReset();}data=next;document.dispatchEvent(new CustomEvent('sn-home-tracking',{detail:data.tracking}));if(layout){setup();activate();}else if(!panel.hidden&&!document.hidden){safeRender(renderHistory,['stations','recent']);safeRender(renderStats,['stats']);safeRender(renderResume,['resume']);}}
let previous=null,last=performance.now(),lastWall=Date.now(),acc=null,pending=[],sending=null,invalid=false;
window.SnStats?.configure({api:fields=>api(fields),shows,stations,csrf:()=>$('directory-dialog').dataset.csrf});
function eventId(){return Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');}
const nativeTracks=new Map();
function nativeReset(){for(const t of nativeTracks.values()){t.epoch=null;t.carry=0;t.unsent=0;t.bins=new Map();t.wallAt=Date.now();}}
function queueRecord(record,seconds,hour=null){while(seconds>0){const n=Math.min(60,seconds);pending.push({...record,seconds:n,event:eventId(),...(Number.isInteger(hour)?{hour}:{})});seconds-=n;}pending=pending.slice(-1500);}
function drainNative(t){
 let remaining=t.unsent;
 for(const [hour,seconds] of t.bins){const n=Math.min(remaining,seconds);if(n>0)queueRecord(t.record,n,hour);remaining-=n;}
 if(remaining>0)queueRecord(t.record,remaining);
 t.unsent=0;t.bins.clear();
}
// Native reports are cumulative wall-clock milliseconds of isPlaying, not media position.
// A delayed/duplicate callback cannot add time twice; an epoch change needs a fresh baseline.
document.addEventListener('sn-native-track',({detail:d})=>{if(!d||!d.job||!d.record||invalid)return;nativeTracks.set(d.job,{record:d.record,last:0,carry:0,unsent:0,epoch:data.tracking?data.epoch:null,bins:new Map(),wallAt:Date.now()});while(nativeTracks.size>64){const id=nativeTracks.keys().next().value,t=nativeTracks.get(id);if(data.tracking&&t.epoch===data.epoch&&t.unsent)drainNative(t);nativeTracks.delete(id);}});
document.addEventListener('sn-native-meter',({detail:d})=>{const t=nativeTracks.get(d?.job);if(!t||!Number.isSafeInteger(d.ms)||d.ms<t.last||invalid)return;const delta=d.ms-t.last;t.last=d.ms;const wall=Date.now(),gap=wall-t.wallAt,hour=(window.SnStats?.hourOfInterval(t.wallAt,wall)??null);t.wallAt=wall;if(!data.tracking||window.snClearing||t.epoch!==data.epoch){t.epoch=data.tracking&&!window.snClearing?data.epoch:null;t.carry=0;t.unsent=0;t.bins.clear();return;}if(delta>86400000)return;t.carry+=delta;const seconds=Math.floor(t.carry/1000);t.carry-=seconds*1000;t.unsent+=seconds;if(seconds&&Number.isInteger(hour)&&gap>=0&&delta<=gap+3000)t.bins.set(hour,(t.bins.get(hour)||0)+seconds);if(t.unsent>=30||d.final)flush();});
function seal(){if(acc?.seconds>=1){const {position,hour,seconds,...record}=acc;queueRecord(record,Math.floor(seconds),hour);}acc=null;}
function tick(){const now=performance.now(),elapsed=(now-last)/1000,wall=Date.now(),hour=(window.SnStats?.hourOfInterval(lastWall,wall,6000)??null);last=now;lastWall=wall;if(invalid||window.snClearing||!data.tracking||window.SnNativeMeterVersion===1){previous=null;acc=null;return;}const curr=RadioPlayer.homeListening();const key=x=>x?x.kind+'|'+x.id+'|'+x.show:'';if(previous&&curr&&key(previous)===key(curr)&&elapsed>0&&elapsed<=6&&(curr.kind==='radio'||(curr.position>previous.position&&curr.position-previous.position<=elapsed*3+1))){if(!acc||key(acc)!==key(curr)||acc.hour!==hour){seal();acc={...curr,seconds:0,hour};}acc.seconds+=elapsed;if(acc.seconds>=30)seal();}else if(key(previous)!==key(curr))seal();previous=curr;}
async function flush(){if(sending)return sending;if(!data.tracking||invalid||window.snClearing)return;seal();for(const t of nativeTracks.values())if(t.epoch===data.epoch&&t.unsent)drainNative(t);if(!pending.length)return;const batch=pending.slice(0,8),epoch=data.epoch;let ok=false;sending=api({operation:'record',epoch,batch:JSON.stringify(batch)},true).then(next=>{if(invalid||window.snClearing||data.epoch!==epoch)return;const ids=new Set(batch.map(x=>x.event));pending=pending.filter(x=>!ids.has(x.event));accept(next);ok=true;}).catch(()=>{}).finally(()=>{sending=null;if(ok&&pending.length&&data.tracking&&data.epoch===epoch)queueMicrotask(flush);});return sending;}
function activate(){if(panel.hidden)return;render();if(sections.has('news')&&(!newsBusy&&(newsFinished===0||newsFinished<shows().length||Date.now()-newsLast>300000)||newsKey!==shows().map(p=>p.id).join('|')))loadNews();if(sections.has('discover')&&!discoveryBusy){const context=discoveryContext();if(context.signature!==discoverySignature)loadDiscover(true);else if(!discovered&&!discoveryDone&&!discoveryError)loadDiscover(false);}}
const topButton=$('home-top');function updateTop(){topButton.hidden=panel.hidden||window.scrollY<220;}
topButton.onclick=()=>window.scrollTo({top:0,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
window.addEventListener('scroll',updateTop,{passive:true});document.addEventListener('radio-section-change',updateTop);
let lastResumeSignature='';function refreshResume(){if(panel.hidden||!sections.has('resume'))return;const m=RadioPlayer.bookmark;const sig=JSON.stringify([m?.episode,m?.position,m?.finished,m?RadioPlayer.homeDuration(m):null]);if(sig!==lastResumeSignature){lastResumeSignature=sig;renderResume();}}
document.addEventListener('radio-player-item',refreshResume);audio.addEventListener('loadedmetadata',refreshResume);audio.addEventListener('durationchange',refreshResume);
setup();document.addEventListener('radio-section-change',({detail})=>{if(detail.section==='home'){activate();const seq=revision;api({operation:'read'}).then(next=>{if(invalid||seq!==revision)return;accept(next);}).catch(()=>{});}});
setInterval(()=>{tick();refreshResume();},2000);setInterval(()=>{flush();if(!panel.hidden)renderResume();},30000);window.addEventListener('pagehide',()=>{tick();flush();});document.addEventListener('visibilitychange',()=>{tick();flush();if(!document.hidden)refreshResume();});window.addEventListener('online',flush);document.addEventListener('sintonauta-invalidate',()=>{invalid=true;pending=[];acc=null;previous=null;nativeTracks.clear();});document.addEventListener('rp-revoked',()=>{if(!panel.hidden)render();});activate();
})();
