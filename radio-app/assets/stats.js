(() => {
'use strict';
const DAY=86400000, HOUR=3600000, num=v=>typeof v==='number'&&Number.isFinite(v)&&v>0?v:0;
const dayMs=d=>Date.parse(d+'T00:00:00Z'), iso=t=>new Date(t).toISOString().slice(0,10);
const shift=(d,n)=>iso(dayMs(d)+n*DAY);
const duration=s=>{s=Math.floor(num(s));return s>=3600?Math.floor(s/3600)+' h '+Math.floor(s/60)%60+' min':s>=60?Math.floor(s/60)+' min':s+' s';};
const allRows=r=>({...r.archive,...r.days});
function range(r,period){
 const cut=r.retention==='30'?r.detailCut:r.retention==='365'?shift(r.today,-364):'0001-01-01';
 const dates=Object.keys(allRows(r)).sort(), first=dates[0]||r.today;
 let start=period==='all'?first:period==='year'?r.today.slice(0,4)+'-01-01':period==='month'?r.today.slice(0,7)+'-01':shift(r.today,-(+period-1));
 start=start>cut?start:cut;
 return {start,end:r.today,days:Math.round((dayMs(r.today)-dayMs(start))/DAY)+1};
}
function aggregate(r,start,end){
 const sum={radio:0,podcast:0,active:0,peak:null,stations:new Map(),podcasts:new Map(),names:new Map(),weekday:Array(7).fill(0),detailedPodcast:0,completed:0};
 for(const [d,row] of Object.entries(allRows(r))){
  if(d<start||d>end)continue;
  const radio=num(row.radio),podcast=num(row.podcast),total=radio+podcast;
  sum.radio+=radio;sum.podcast+=podcast;
  if(total){sum.active++;if(!sum.peak||total>sum.peak.seconds||(total===sum.peak.seconds&&d<sum.peak.date))sum.peak={date:d,seconds:total};sum.weekday[(new Date(dayMs(d)).getUTCDay()+6)%7]+=total;}
  if(d>=r.detailCut){
   sum.detailedPodcast+=podcast;
   for(const [id,s] of Object.entries(row.stations||{}))if(num(s))sum.stations.set(id,(sum.stations.get(id)||0)+num(s));
   for(const [id,s] of Object.entries(row.podcasts||{}))if(num(s))sum.podcasts.set(id,(sum.podcasts.get(id)||0)+num(s));
   for(const [id,n] of Object.entries(row.podcast_names||{}))if(typeof n==='string'&&n)sum.names.set(id,n);
  }
 }
 for(const [d,n] of Object.entries(r.completed||{}))if(d>=start&&d<=end)sum.completed+=num(n);
 sum.total=sum.radio+sum.podcast;
 return sum;
}
function streaks(r,start,end){
 const rows=allRows(r),active=Object.keys(rows).filter(d=>d>=start&&d<=end&&num(rows[d].radio)+num(rows[d].podcast)>0).sort();
 let previous=null,current=0,best=0;
 for(const d of active){current=previous!==null&&shift(previous,1)===d?current+1:1;best=Math.max(best,current);previous=d;}
 const live=previous===end||previous===shift(end,-1)?current:0;
 return {current:live,best};
}
function comparison(r,p){
 if(!['7','30','90','365'].includes(p))return null;
 const n=+p,end=shift(r.today,-1),start=shift(end,-n+1),prevEnd=shift(start,-1),prevStart=shift(prevEnd,-n+1);
 const first=Object.keys(allRows(r)).sort()[0];
 const cut=r.retention==='30'?r.detailCut:r.retention==='365'?shift(r.today,-364):'0001-01-01';
 if(!first||prevStart<first||prevStart<cut)return null;
 const a=aggregate(r,start,end).total,b=aggregate(r,prevStart,prevEnd).total;
 return {current:a,previous:b,percent:b?Math.round((a-b)*100/b):null,days:n,start,end,prevStart,prevEnd};
}
function hourMatrix(r,start,end){
 const values=Array.from({length:7},()=>Array(24).fill(0));let measured=0;
 for(const [key,row] of Object.entries(r.hours||{})){
  const ms=Number(key)*HOUR;if(!Number.isFinite(ms))continue;
  const d=iso(ms);if(d<start||d>end)continue;
  const local=new Date(ms),s=num(row.radio)+num(row.podcast);
  values[(local.getDay()+6)%7][local.getHours()]+=s;measured+=s;
 }
 return {values,measured};
}
function hourOfInterval(from,to,maxGap=120000){
 if(!Number.isFinite(from)||!Number.isFinite(to)||to<from||to-from>maxGap)return null;
 return Math.floor(from/HOUR)===Math.floor(to/HOUR)?Math.floor(to/HOUR):null;
}
function themes(r,sum,byId){
 const result=new Map();let known=0;
 for(const [id,seconds] of sum.podcasts){
  const show=byId.get(id),raw=show?.meta?.category||show?.category;
  const name=typeof raw==='string'&&raw.trim()?raw.trim():'Sin categoría';
  result.set(name,(result.get(name)||0)+seconds);known+=seconds;
 }
 const missing=Math.max(0,sum.detailedPodcast-known);
 if(missing)result.set('Sin desglose',(result.get('Sin desglose')||0)+missing);
 return result;
}
const core={range,aggregate,streaks,comparison,hourMatrix,hourOfInterval,themes,duration,shift};
if(typeof module!=='undefined'&&module.exports){module.exports=core;return;}
const $=id=>document.getElementById(id),dialog=$('sn-stats-dialog');
if(!dialog)return;
const content=$('sn-stats-content'),period=$('sn-stats-period'),retention=$('sn-stats-retention'),status=$('sn-stats-status');
let context=null,report=null,busy=false,serial=0,selectedPodcast='',opener=null,jumpToPodcast=false;
const el=(tag,text='',cls='')=>{const n=document.createElement(tag);n.textContent=text;if(cls)n.className=cls;return n;};
const button=(text,fn,cls='quiet')=>{const b=el('button',text,cls);b.type='button';b.addEventListener('click',fn);return b;};
const fmtDate=d=>new Date(dayMs(d)).toLocaleDateString('es-ES',{day:'numeric',month:'short',year:'numeric',timeZone:'UTC'});
const fmtShort=d=>new Date(dayMs(d)).toLocaleDateString('es-ES',{day:'numeric',month:'short',timeZone:'UTC'});
const fmtWeek=d=>new Date(dayMs(d)).toLocaleDateString('es-ES',{weekday:'long',timeZone:'UTC'});
const addNote=(n,s)=>n.append(el('p',s,'sn-stats-small'));
const section=(label,parent=content)=>{const n=el('section','','sn-stats-section');n.append(el('h3',label));parent.append(n);return n;};
function message(t,error=false){status.textContent=t;status.classList.toggle('error',error);}
function lock(v){busy=v;$('sn-stats-refresh').disabled=v;$('sn-stats-retention-save').disabled=v||!report;retention.disabled=v;period.disabled=v||!report;$('sn-stats-download').disabled=v||!report;dialog.setAttribute('aria-busy',String(v));}
function choices(){
 const options=[['7','7 días'],['30','30 días'],['month','Este mes']];
 if(report.retention!=='30')options.push(['90','90 días'],['365','365 días'],['year','Este año']);
 if(report.retention==='forever')options.push(['all','Todo']);
 const saved=period.value;period.replaceChildren();
 for(const [value,name] of options){const o=el('option',name);o.value=value;period.append(o);}
 period.value=options.some(o=>o[0]===saved)?saved:'30';
 retention.value=report.retention;
}
async function request(fields){
 if(!context)throw Error('Estadísticas no disponibles.');
 return context.api(fields);
}
async function load(){
 if(busy||!dialog.open)return;
 const token=++serial;lock(true);message('Consultando tus estadísticas…');
 try{
  const result=await request({operation:'statistics'});
  if(!dialog.open||token!==serial)return;
  if(!result||!result.today||!result.days)throw Error('No se pudieron leer las estadísticas.');
  report=result;choices();render();if(jumpToPodcast){jumpToPodcast=false;$('sn-stats-individual')?.scrollIntoView({block:'start'});}message(report.tracking?'':'El registro está desactivado; ves los datos ya guardados.');
 }catch(err){if(dialog.open&& token===serial)message(err.message||'No se pudo consultar.',true);}
 finally{if(token===serial)lock(false);}
}
function metric(parent,label,value,small=''){
 const m=el('div','','sn-stats-metric');m.append(el('small',label),el('strong',value));if(small)m.append(el('span',small));parent.append(m);
}
function rank(parent,entries,kind='podcast',click=null,denominator=null){
 const rows=[...entries].filter(x=>num(x[1])>0).sort((a,b)=>b[1]-a[1]||String(a[0]).localeCompare(String(b[0])));
 const max=Math.max(1,...rows.map(x=>x[1]));for(const [id,seconds,name] of rows){
  const row=el('div','','sn-stats-rank '+kind),label=click?button(name||id,()=>click(id),'sn-stats-rank-label'):el('span',name||id,'sn-stats-rank-label');
  const val=el('strong',duration(seconds)+(denominator?' · '+Math.round(seconds*100/denominator)+' %':''));
  row.append(label,val);const bar=el('div','','sn-stats-rankbar'),fill=el('i');fill.style.width=Math.min(100,seconds/max*100)+'%';bar.append(fill);row.append(bar);parent.append(row);
 }
 if(!rows.length)addNote(parent,'No hay datos desglosados para este periodo.');
}
function calendar(r,rg){
 const n=section('Calendario de escucha'),start=rg.start>shift(rg.end,-364)?rg.start:shift(rg.end,-364);
 if(start!==rg.start)addNote(n,'Vista de los últimos 365 días del periodo seleccionado.');
 const rows=allRows(r),dates=[];for(let d=start;d<=rg.end;d=shift(d,1))dates.push(d);
 const max=Math.max(1,...dates.map(d=>num(rows[d]?.radio)+num(rows[d]?.podcast)));
 const frame=el('div','','sn-stats-cal-frame'),grid=el('div','','sn-stats-calendar'),details=el('p','Toca un día para consultar sus tiempos.','sn-stats-small');
 const labels=el('div','','sn-stats-cal-labels');for(const day of ['L','M','X','J','V','S','D'])labels.append(el('span',day));frame.append(labels);
 const offset=(new Date(dayMs(start)).getUTCDay()+6)%7;grid.style.setProperty('--weeks',String(Math.ceil((dates.length+offset)/7)));
 for(let i=0;i<offset;i++)grid.append(el('span','','sn-stats-cal-empty'));
 for(const d of dates){
  const rec=rows[d],radio=num(rec?.radio),podcast=num(rec?.podcast),seconds=radio+podcast,level=seconds?Math.min(4,Math.max(1,Math.ceil(seconds/max*4))):0;
  const label=fmtDate(d)+': radio '+duration(radio)+', podcasts '+duration(podcast);
  const cell=button('',()=>{details.textContent=label;},'sn-stats-cell level-'+level);cell.title=label;cell.setAttribute('aria-label',label);grid.append(cell);
 }
 frame.append(grid);n.append(frame,details);addNote(n,'Días en UTC · Los colores representan duración relativa, no episodios.');
}
function hours(r,rg){
 const n=section('A qué horas escuchas'),h=hourMatrix(r,rg.start,rg.end);
 if(!h.measured){addNote(n,'El registro horario comienza con esta versión. Los intervalos sin horario fiable (por ejemplo, sincronizaciones retrasadas) no se atribuyen a una hora.');return;}
 const max=Math.max(1,...h.values.flat()),frame=el('div','','sn-stats-hours-frame'),grid=el('div','','sn-stats-hours');
 grid.append(el('span',''));
 for(let i=0;i<24;i++)grid.append(el('span',i%3===0?String(i).padStart(2,'0'):'','sn-stats-hour-label'));
 const info=el('p','Toca una casilla para consultar el detalle.','sn-stats-small');
 for(let d=0;d<7;d++){
  grid.append(el('span',['L','M','X','J','V','S','D'][d],'sn-stats-hour-label'));
  for(let i=0;i<24;i++){
   const seconds=h.values[d][i],level=seconds?Math.min(4,Math.max(1,Math.ceil(seconds/max*4))):0;
   const label=['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'][d]+' '+String(i).padStart(2,'0')+':00 · '+duration(seconds);
   const cell=button('',()=>{info.textContent=label;},'sn-stats-cell level-'+level);cell.title=label;cell.setAttribute('aria-label',label);grid.append(cell);
  }
 }
 frame.append(grid);n.append(frame,info);addNote(n,'Hora local de este dispositivo · '+duration(h.measured)+' con horario medido. No incluye escuchas cuyo horario no se pudo determinar; se conserva un máximo de 30 días.');
}
function render(){
 if(!report)return;content.replaceChildren();const rg=range(report,period.value),s=aggregate(report,rg.start,rg.end),st=streaks(report,rg.start,rg.end);$('sn-stats-dates').textContent=fmtDate(rg.start)+' – '+fmtDate(rg.end);
 $('sn-stats-export').elements.period.value=period.value;
 const k=el('div','','sn-stats-metrics'),detailShort=rg.start<report.detailCut;
 metric(k,'Tiempo de escucha',duration(s.total),'Radio y podcasts');
 metric(k,'Media por día',duration(s.total/Math.max(1,rg.days)),'Incluye los días sin registros');
 metric(k,'Días activos',s.active+' / '+rg.days);
 metric(k,'Mejor racha',st.best+' días','Racha actual: '+st.current);
 metric(k,'Día más activo',s.peak?fmtShort(s.peak.date):'—',s.peak?duration(s.peak.seconds):'No hay datos');
 metric(k,'Podcasts distintos',String(s.podcasts.size),detailShort?'Últimos 30 días disponibles':'Con tiempo desglosado');
 metric(k,'Emisoras distintas',String(s.stations.size),detailShort?'Últimos 30 días disponibles':'Con tiempo desglosado');
 metric(k,'Episodios terminados',String(s.completed),'Finalizaciones registradas · hasta 30 días');
 content.append(k);
 if(!s.total)addNote(content,'Todavía no hay escucha registrada en este periodo. No se estiman datos anteriores.');
 const comp=comparison(report,period.value),trend=section('Evolución y comparativa');
 if(comp){
  metric(trend,'Últimos '+comp.days+' días completos',duration(comp.current),fmtShort(comp.start)+' – '+fmtShort(comp.end));
  metric(trend,'Periodo anterior',duration(comp.previous),fmtShort(comp.prevStart)+' – '+fmtShort(comp.prevEnd));
  addNote(trend,comp.percent===null?(comp.current?'Actividad nueva; el periodo anterior fue cero.':'Ambos periodos sin escucha.'):(comp.percent>0?'+':'')+comp.percent+' % respecto al anterior.');
 }else addNote(trend,'La comparación necesita dos periodos completos con cobertura suficiente. Selecciona 7 días si aún no tienes un historial largo.');
 const split=section('Radio y podcasts');const radio=s.total?s.radio/s.total:0,bar=el('div','','sn-stats-split'),a=el('i'),b=el('i');a.style.width=(radio*100)+'%';b.style.width=(s.total?(1-radio)*100:0)+'%';bar.append(a,b);
 split.append(bar,el('p','Radio · '+duration(s.radio)+(s.total?' ('+Math.round(radio*100)+' %)':'')),el('p','Podcasts · '+duration(s.podcast)+(s.total?' ('+(100-Math.round(radio*100))+' %)':'')));
 calendar(report,rg);
 const week=section('Días de la semana más activos');rank(week,s.weekday.map((v,i)=>[['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'][i],v]),'radio');
 hours(report,rg);
 const ps=new Map((context?.shows?.()||[]).map(p=>[p.id,p])),ss=new Map((context?.stations?.()||[]).map(p=>[p.id,p]));
 const pname=id=>ps.get(id)?.name||s.names.get(id)||'Podcast sin nombre',sname=id=>ss.get(id)?.name||'Emisora no disponible';
 const pRank=section('Podcasts más escuchados');
 if(detailShort)addNote(pRank,'El desglose por podcast solo se conserva durante los últimos 30 días.');
 const pe=[...s.podcasts].map(([id,v])=>[id,v,pname(id)]).sort((a,b)=>b[1]-a[1]);
 rank(pRank,pe.slice(0,10),'podcast',id=>{selectedPodcast=id;render();$('sn-stats-individual')?.scrollIntoView({block:'start'});},s.detailedPodcast);
 const stationRank=section('Emisoras más escuchadas');if(detailShort)addNote(stationRank,'Detalle disponible hasta 30 días.');
 rank(stationRank,[...s.stations].map(([id,v])=>[id,v,sname(id)]).sort((a,b)=>b[1]-a[1]).slice(0,10),'radio');
 const thematic=section('Temáticas de podcasts');
 addNote(thematic,'Usamos solamente las categorías disponibles en las fichas; no se adivina la categoría de un podcast.');
 rank(thematic,[...themes(report,s,ps)].map(([name,value])=>[name,value]),'podcast',null,s.detailedPodcast);
 const individual=section('Estadísticas por podcast');individual.id='sn-stats-individual';
 const select=el('select');select.setAttribute('aria-label','Seleccionar podcast');
 const choices=new Map([...ps].map(([id,p])=>[id,p.name]));for(const [id,,name] of pe)choices.set(id,name);
 if(selectedPodcast&&!choices.has(selectedPodcast))choices.set(selectedPodcast,'Podcast seleccionado');
 const empty=el('option','Selecciona un podcast');empty.value='';select.append(empty);
 for(const [id,name] of [...choices].sort((a,b)=>a[1].localeCompare(b[1],'es'))){const o=el('option',name);o.value=id;select.append(o);}
 select.value=selectedPodcast;select.addEventListener('change',()=>{selectedPodcast=select.value;paintIndividual();});
 const out=el('div');individual.append(select,out);
 function paintIndividual(){
  out.replaceChildren();if(!selectedPodcast)return;
  const sec=s.podcasts.get(selectedPodcast)||0;
  let active=0,peak=0;for(const [date,row] of Object.entries(report.days)){if(date<rg.start||date>rg.end)continue;const v=num(row.podcasts?.[selectedPodcast]);if(v){active++;peak=Math.max(peak,v)}}
  const x=el('div','','sn-stats-metrics');metric(x,'Tiempo escuchado',duration(sec));metric(x,'Días de escucha',String(active));metric(x,'Máximo en un día',duration(peak));metric(x,'Proporción de podcasts',s.detailedPodcast?Math.round(sec*100/s.detailedPodcast)+' %':'—');out.append(x);addNote(out,'Detalle de tiempo disponible únicamente durante los últimos 30 días.');
 }
 paintIndividual();
 const summary=section('Tu resumen del periodo');
 addNote(summary,s.total?('Has escuchado '+duration(s.total)+' en '+s.active+' días. '+(s.peak?'Tu día más intenso fue el '+fmtWeek(s.peak.date)+' ('+fmtShort(s.peak.date)+'). ':'')+(pe.length?'Tu podcast más escuchado del desglose reciente ha sido '+pe[0][2]+'.':'')):'El resumen estará disponible cuando registres escuchas.');
}
$('sn-stats-close').addEventListener('click',()=>dialog.close());
dialog.addEventListener('close',()=>{serial++;report=null;content.replaceChildren();message('');lock(false);if(opener?.isConnected)opener.focus({preventScroll:true});opener=null;});
period.addEventListener('change',render);
$('sn-stats-refresh').addEventListener('click',load);
$('sn-stats-export').addEventListener('submit',e=>{if(!report){e.preventDefault();return;}e.target.elements.csrf.value=context.csrf();e.target.elements.period.value=period.value;});
$('sn-stats-retention-form').addEventListener('submit',async e=>{
 e.preventDefault();if(busy||!report)return;
 const value=retention.value;if(value===report.retention)return;
 const longer=value==='forever'||(value==='365'&&report.retention==='30');
 const confirmed=window.confirm(longer?'¿Conservar voluntariamente los totales diarios durante '+(value==='forever'?'un plazo indefinido':'365 días')+'? Los detalles seguirán caducando a 30 días.':'¿Reducir el plazo? Se eliminarán los totales que superen el nuevo límite.');
 if(!confirmed){retention.value=report.retention;return;}
 lock(true);message('Guardando plazo…');const token=++serial;
 try{
  const result=await request({operation:'stats_retention',retention:value});
  if(!dialog.open||token!==serial)return;
  report=result;choices();render();message('Plazo guardado.');
 }catch(err){if(dialog.open&& token===serial){retention.value=report.retention;message(err.message||'No se pudo guardar.',true);}}
 finally{if(token===serial)lock(false);}
});
document.addEventListener('sintonauta-invalidate',()=>{if(dialog.open)dialog.close();report=null;content.replaceChildren();});
window.SnStats={configure(cfg){context=cfg;},open(id=''){
 if(!context)return;selectedPodcast=typeof id==='string'?id:'';jumpToPodcast=!!selectedPodcast;opener=document.activeElement;
 if(!dialog.open)dialog.showModal();load();
},hourOfInterval};
})();
