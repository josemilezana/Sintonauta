(() => {
'use strict';
const stations = new Map(JSON.parse(document.getElementById('station-data').textContent).map(s => [s.id, s]));
const grid = document.getElementById('station-list');
const player = document.querySelector('.player');
const audio = document.getElementById('audio'), toggle = document.getElementById('toggle');
const status = document.getElementById('status');
// El navegador y la PWA conservan su propia sesión de medios. En la APK
// los botones del sistema se gestionan solo en los servicios Android.
const webSession = !window.SintonautaTransporteNativo && !window.SintonautaRadioNativa && 'mediaSession' in navigator;
let current = null, hls = null, generation = 0, timeout;
let localAudio=null;
let pendingResume=null, lastSave=0;
const controls=document.getElementById('podcast-controls'), seek=document.getElementById('seek');
const isPodcast=()=>current?.kind==='podcast';
const account=JSON.parse(document.getElementById('account-data').textContent);
const storagePrefix='radioapp.'+account.id+'.';
const store = {
 get(k){try{
  let value=localStorage.getItem(storagePrefix+k);
  if(value===null && account.legacy_owner){value=localStorage.getItem('radioapp.'+k);if(value!==null)localStorage.setItem(storagePrefix+k,value)}
  return value;
 }catch{return null}},
 set(k,v){if(account.guest && !window.RadioDownloads?.active)return;try{localStorage.setItem(storagePrefix+k,v)}catch{}}
};
const resumeData = JSON.parse(document.getElementById('listening-data').textContent);
const clockStart = performance.now();
let bookmark = resumeData.point, acknowledged = bookmark?.updated || 0;
try {
 const local = JSON.parse(store.get('listening-point'));
 if (local?.updated > acknowledged) bookmark = local;
} catch { /* The account copy is available even when browser storage is disabled. */ }
let lastAttempt = 0, sending = 0, sendAgain = false, marksClosed = false;
let keepEpisodeStates = JSON.parse(document.getElementById('home-data').textContent).tracking === true;
const pendingMarks = new Map();
function rememberMark(mark){
 if(!keepEpisodeStates||marksClosed||window.snClearing||!mark)return;
 pendingMarks.set(mark.episode,mark);
 if(pendingMarks.size>64)pendingMarks.delete(pendingMarks.keys().next().value);
}
document.addEventListener('sn-home-tracking',({detail})=>{
 keepEpisodeStates=detail===true;
 if(!keepEpisodeStates)pendingMarks.clear();
});
document.addEventListener('sintonauta-invalidate',()=>{marksClosed=true;pendingMarks.clear();});
function syncBookmark(immediate = false) {
 if(window.snClearing||marksClosed)return;
 if(sending){if(immediate)sendAgain=true;return;}
 if(!immediate && Date.now()-lastAttempt<30000)return;
 // A previously queued point must be recorded even if another episode is now playing.
 const point=pendingMarks.values().next().value || (bookmark&&bookmark.updated>acknowledged?bookmark:null);
 if(!point)return;
 const stamp=point.updated;
 const body=new URLSearchParams({...RadioDownloads.fields(point.episode),point:JSON.stringify(point),csrf:document.getElementById('directory-dialog').dataset.csrf});
 sending=stamp;lastAttempt=Date.now();let ok=false;
 fetch('index.php?account=listening_point',{method:'POST',body,keepalive:true})
  .then(async response=>{
   if(!response.ok){
    if([400,403,404].includes(response.status)&&pendingMarks.get(point.episode)?.updated===stamp)pendingMarks.delete(point.episode);
    return;
   }
   const {updated,episode_state}=await response.json();
   if(!Number.isSafeInteger(updated))return;
   acknowledged=Math.max(acknowledged,updated);ok=true;
   if(pendingMarks.get(point.episode)?.updated===stamp)pendingMarks.delete(point.episode);
   if(episode_state)document.dispatchEvent(new CustomEvent('sn-episode-state',{detail:episode_state}));
   document.dispatchEvent(new Event('sn-episode-state-local'));
  }).catch(()=>{})
  .finally(()=>{
   sending=0;
   const again=sendAgain;sendAgain=false;
   if(ok&&(again||[...pendingMarks.values()].some(p=>p.episode!==point.episode||p.finished)))syncBookmark(true);
  });
}
window.addEventListener('online', () => syncBookmark(true));
// Only overflowed podcast titles move, with a pause at both ends. Preserve textContent for Android metadata.
const titleNode=document.getElementById('player-title');
let titleFrame=0;
function titleLayout(){
 titleFrame=0;const expanded=document.getElementById('player-expand').getAttribute('aria-expanded')==='true';
 const active=document.body.classList.contains('podcast-playing')&&!expanded;
 const track=titleNode.firstElementChild;
 if(!active){titleNode.classList.remove('sn-title-scroll');if(track?.classList.contains('sn-title-track'))titleNode.textContent=track.textContent;return;}
 if(!track?.classList.contains('sn-title-track')){const span=document.createElement('span');span.className='sn-title-track';span.textContent=titleNode.textContent;titleNode.replaceChildren(span);}
 const distance=Math.max(0,Math.ceil(titleNode.firstElementChild.getBoundingClientRect().width-titleNode.clientWidth));
 const old=titleNode.classList.contains('sn-title-scroll');titleNode.classList.toggle('sn-title-scroll',distance>2);
 const px=distance+'px';if(titleNode.style.getPropertyValue('--sn-title-distance')!==px){titleNode.style.setProperty('--sn-title-distance',px);titleNode.style.setProperty('--sn-title-time',Math.max(7,distance/30+4)+'s');}
}
function titleRefresh(){if(!titleFrame)titleFrame=requestAnimationFrame(titleLayout);}
new MutationObserver(titleRefresh).observe(titleNode,{childList:true,characterData:true,subtree:true});
if('ResizeObserver' in window)new ResizeObserver(titleRefresh).observe(titleNode);
window.addEventListener('resize',titleRefresh);document.addEventListener('radio-player-item',titleRefresh);document.getElementById('player-expand').addEventListener('click',titleRefresh);titleRefresh();

const expand = document.getElementById('player-expand');
const options = document.getElementById('player-options');
const miniProgress = document.getElementById('mini-progress');
function setExpanded(open) {
 options.hidden = !open;
 document.body.classList.toggle('player-expanded',open);
 expand.setAttribute('aria-expanded', String(open));
 expand.title = options.hidden ? 'Ampliar reproductor' : 'Reducir reproductor';
 expand.setAttribute('aria-label', expand.title);
}
expand.onclick = () => setExpanded(options.hidden);
const rateSelect = document.getElementById('pod-rate');
const modeButton = document.getElementById('pod-mode');
const previousButton=document.getElementById('episode-prev'), nextButton=document.getElementById('episode-next');
const locateButton=document.getElementById('player-locate'), addButton=document.getElementById('player-add');
const remainingLabel=document.getElementById('sleep-remaining');
let navigationJob=null;
const sleepButton = document.getElementById('sleep-open');
const sleepDialog = document.getElementById('sleep-dialog');
const sleepInput = document.getElementById('sleep-minutes');
let queue = null, continuous = false;
let sleepUntil = 0, sleepTick;

const savedRate = store.get('podcast-rate');
if ([...rateSelect.options].some(option => option.value === savedRate)) rateSelect.value = savedRate;
let shuffle = store.get('podcast-mode') === 'shuffle';
function drawMode() {
 const forced=!!queue?.feed.listenQueue;
 modeButton.textContent = forced ? 'Cola · Secuencial' : shuffle ? 'Aleatorio' : queue?.feed.playlist ? 'Secuencial' : 'Cronológico';
 modeButton.disabled=forced;modeButton.setAttribute('aria-pressed',String(shuffle&&!forced));
}
drawMode();
function applyRate() {
 const rate = isPodcast() ? Number(rateSelect.value) : 1;
 audio.defaultPlaybackRate = rate;
 audio.playbackRate = rate;
}
rateSelect.onchange = () => {store.set('podcast-rate', rateSelect.value); applyRate()};
modeButton.onclick = () => {
 if(queue?.feed.listenQueue)return;
 shuffle = !shuffle;
 store.set('podcast-mode', shuffle ? 'shuffle' : 'chronological');
 syncNavigation();
};
const volume = document.getElementById('volume');
const savedVolume = store.get('volume');
audio.volume = savedVolume === null ? .8 : Math.min(1,Math.max(0,Number(savedVolume)||0));
volume.value = audio.volume;
volume.oninput = () => {audio.volume = Number(volume.value);store.set('volume',volume.value)};
function message(s){status.textContent=s;status.title=s}
const live = createRadioLive(audio, label => { message(label); sync(); });
function sync(){
 player.hidden = !current;
 if (!current && !options.hidden) setExpanded(false);
 const podcastPause = !audio.paused && isPodcast();
 const retry = live.phase === 'manual';
 const waiting = ['backoff','reopening','offline'].includes(live.phase);
 player.classList.toggle('radio-notice', waiting || retry);
 toggle.dataset.state=retry?'retry':live.active?'stop':podcastPause?'pause':'play';
 toggle.textContent=retry?'Reintentar':'';
 const label=retry?'Reintentar':live.active?(waiting?'Detener reconexión':'Detener'):
    current?.offer?'Continuar desde '+timeLabel(current.offer.position):podcastPause?'Pausar':'Reproducir';
 toggle.setAttribute('aria-label',label);
 toggle.title=label;
 grid.querySelectorAll('.station').forEach(b=>{
  const selected = current && !isPodcast() && b.dataset.id===current.id;
  b.classList.toggle('selected',!!selected); b.querySelector('.station-play').setAttribute('aria-pressed',String(!!selected));
 });
 if(webSession) navigator.mediaSession.playbackState=(live.active || !audio.paused)?'playing':'paused';
 syncNavigation();
 document.dispatchEvent(new Event('radio-player-change'));
}
function reset(){
 navigationJob=null;saveProgress(true);pendingResume=null;clearTimeout(timeout);generation++;
 if(!live.cancel()){
  audio.pause();
  if(hls){hls.destroy();hls=null}
  audio.removeAttribute('src');audio.load();
 }
 if(localAudio){URL.revokeObjectURL(localAudio);localAudio=null}
}
function fail(text){continuous=false;reset();message(text);sync()}
function select(s,play=true,startAt=null){
 if(s.policy){
  if(play && s.policy==='web' && /^https:\/\//.test(s.web))window.open(s.web,'_blank','noopener,noreferrer');
  else if(play)message('Esta emisora está suspendida.');
  return;
 }
 if(s.kind==='podcast' && SN.banned(s.show,s.episode)){message('Contenido suspendido en esta instalación.');return;}
 if(play && s.kind==='podcast' && RPPrivacy.blocked(s.show,s.episode) && !RadioDownloads.has(s.id)){
  select(s,false,startAt);
  const token=generation;
  message('Se necesita permiso para conectar con iVoox.');
  RPPrivacy.review().then(ok=>{
   if(token===generation && current===s && ok && RPPrivacy.allowed())select(s,true,startAt);
  });
  return;
 }

 reset();current=s;
 continuous=isPodcast()&&play;
 if(!isPodcast()){queue=null;clearSleepTimer();if(sleepDialog.open)sleepDialog.close()}
 applyRate();
 document.querySelector('.player-bar').classList.toggle('has-resume',!!s.offer);
 miniProgress.hidden=!isPodcast();miniProgress.value=0;
 toggle.disabled=false;controls.hidden=!isPodcast();document.body.classList.toggle('podcast-playing',isPodcast());seek.value=0;seek.disabled=true;document.getElementById('elapsed').textContent='0:00';document.getElementById('duration').textContent='0:00';
 document.getElementById('player-title').textContent=s.name;
 document.getElementById('player-region').textContent=s.region;
 const logo=document.getElementById('player-logo');logo.textContent=s.short;logo.style.background=s.color;
 if(s.show && (s.episode||s.show.feed)){
  const img=document.createElement('img');
  img.alt='';img.className='player-image';
  RPPrivacy.artwork(img,s.logo,s.show,s.episode);
  logo.replaceChildren(img);logo.style.background='#fff';
 }else if(s.logo && SN.art(s.logo,s.show,s.episode)){
  const img=document.createElement('img');
  const alternatives=[...new Set([s.episode?.image,s.fallbackLogo])].filter(url=>url && url!==s.logo);
  img.alt='';img.referrerPolicy='no-referrer';img.className='player-image';
  img.onerror=()=>{
   if(current!==s || img.parentNode!==logo)return;
   if(alternatives.length){RPPrivacy.artwork(img,alternatives.shift(),s.show,s.episode);return}
   logo.textContent=s.short;logo.style.background=s.color;
  };
  RPPrivacy.artwork(img,s.logo,s.show,s.episode);logo.replaceChildren(img);logo.style.background='#fff';
 }
 const web=document.getElementById('official');web.textContent=s.episode?.preview?'Completo en iVoox ↗':'Web oficial ↗';web.hidden=!s.web;if(s.web)web.href=s.web;else web.removeAttribute('href');
 if(!isPodcast())store.set('station',s.id);sync();
 if(webSession && 'MediaMetadata' in window) navigator.mediaSession.metadata=new MediaMetadata({title:s.name,artist:s.region,album:isPodcast()?'Sintonauta · Podcasts':'Sintonauta · En directo'});
 if(!play){message(s.offer?'Continuar desde '+timeLabel(s.offer.position):isPodcast()?'En pausa':'Pulsa reproducir para conectar');return}
 if(!isPodcast()){live.start(s);return}
 message('Conectando…');const token=generation;
 timeout=setTimeout(()=>{if(token===generation)fail('La señal tarda demasiado. Reintenta o abre la web oficial.')},20000);
 function start(){audio.play().catch(err=>{if(token!==generation)return;clearTimeout(timeout);if(err.name==='NotAllowedError')message('Pulsa reproducir para iniciar el audio.');else fail('No se puede reproducir. Reintenta o abre la web oficial.');sync()})}
 if(s.type==='hls' && !audio.canPlayType('application/vnd.apple.mpegurl')){
  if(!window.Hls || !Hls.isSupported()){fail('Este navegador no admite esta señal. Abre la web oficial.');return}
  hls=new Hls({enableWorker:true});hls.loadSource(s.url);hls.attachMedia(audio);
  hls.on(Hls.Events.MANIFEST_PARSED,()=>{if(token===generation)start()});
  hls.on(Hls.Events.ERROR,(_,data)=>{if(token===generation&&data.fatal)fail('Se ha interrumpido la señal. Pulsa reproducir para reconectar.')});
 }else{
  if(isPodcast())pendingResume=startAt ?? (bookmark?.episode===s.id ? bookmark.position : Number(store.get('progress.'+s.id))||0);
  if(isPodcast())audio.sintonautaStart?.(pendingResume);
  if(isPodcast() && RadioDownloads.has(s.id)){
   RadioDownloads.audioUrl(s.id).then(url=>{
    if(token!==generation){if(url)URL.revokeObjectURL(url);return;}
    if(!url && RPPrivacy.blocked(s.show,s.episode)){fail('No se pudo abrir la descarga local.');return}
    localAudio=url;audio.src=url || s.url;start();
   }).catch(()=>{if(token===generation){if(RPPrivacy.blocked(s.show,s.episode))fail('No se pudo abrir la descarga local.');else{audio.src=s.url;start();}}});
  }else{audio.src=s.url;start();}
 }
}
function pausePodcast(text){
 continuous=false;
 generation++;
 clearTimeout(timeout);
 audio.pause();
 saveProgress(true);
 message(text);
 sync();
}
function stop(){if(isPodcast()){pausePodcast('En pausa · Puedes continuar aquí');return}reset();message('Detenida · Al reproducir volverás al directo');sync()}
function playCurrent(){
 if(!current || live.active)return;
 if(isPodcast()&&SN.banned(current.show,current.episode)){message('Contenido suspendido en esta instalación.');return;}
 if(isPodcast() && RPPrivacy.blocked(current.show,current.episode) && !RadioDownloads.has(current.id)){
  const token=generation;
  RPPrivacy.review().then(ok=>{if(token===generation && ok && RPPrivacy.allowed())playCurrent()});
  return;
 }

 if(current.offer){
  const choice=current, token=++generation;
  toggle.disabled=true;message('Buscando el episodio…');
  function resumeFailed(error){
   if(token!==generation || current!==choice)return;
   toggle.disabled=false;
   if(error.name==='AbortError' || error instanceof TypeError)message('No se pudo cargar el podcast. Pulsa para reintentar.');
   else message(error.message || 'No se pudo recuperar el episodio. Pulsa para reintentar.');
  }
  function resume(result){
   if(token!==generation || current!==choice)return;
   queue=makeQueue(result.feed);
   playQueued(result.episode,choice.offer.position);
  }
  try {
   const result=choice.resolved || choice.resolve(()=>token===generation && current===choice);
   if(result instanceof Promise) result.then(resume).catch(resumeFailed);
   else resume(result);
  } catch(error){resumeFailed(error)}
 }else if(isPodcast()&&audio.getAttribute('src')){
  if(expireSleepTimer())return;
  const token=++generation;
  continuous=true;
  audio.play().catch(()=>{if(token===generation)pausePodcast('No se pudo reproducir. Abre la web del podcast.')});
 }else select(current);
}
function homeDurationSeconds(value){
 if(typeof value==='string'){
  const parts=value.trim().split(':');if(parts.length>3||parts.some(x=>!/^\d+$/.test(x)))return null;
  value=parts.reduce((n,x)=>n*60+Number(x),0);
 }
 return Number.isFinite(value)&&value>0&&value<=31536000?Math.floor(value):null;
}
function saveProgress(immediate = false) { if(window.snClearing)return;
 if (isPodcast() && !current.offer && pendingResume === null && audio.getAttribute('src') && audio.readyState >= 1) {
  const position = audio.ended ? 0 : Math.floor(audio.currentTime);
  const preview=!!(current.episode?.preview||current.episode?.originals);
  const duration=homeDurationSeconds(audio.duration)||(!preview?homeDurationSeconds(current.episode?.duration):null)||null;
  if (Number.isFinite(position) && (position > 0 || audio.ended || bookmark?.episode === current.id)) {
   if (bookmark?.episode !== current.id || bookmark.position !== position || bookmark.finished !== audio.ended || (bookmark.duration??null)!==duration) {
    const updated = Math.max((bookmark?.updated || 0) + 1, Math.floor(resumeData.clock + performance.now() - clockStart));
    const previousState=bookmark&&[bookmark.episode,bookmark.finished,bookmark.position>0].join('|');
    bookmark = {show:current.showId, list:current.listId || null, showName:current.region, episode:current.id, title:current.name.slice(0,360), page:current.page,
     publishedAt:current.episode?.publishedAt ?? null, position, duration, finished:audio.ended, preview:!!(current.episode?.preview||current.episode?.originals), updated};
    store.set('listening-point',JSON.stringify(bookmark));
    rememberMark(bookmark);
    if(previousState!==[bookmark.episode,bookmark.finished,bookmark.position>0].join('|'))document.dispatchEvent(new Event('sn-episode-state-local'));
   }
   store.set('progress.'+current.id,String(position));
  }
 }
 syncBookmark(immediate);
}
document.addEventListener('rp-revoked',()=>{
 if(!isPodcast() || !RPPrivacy.blocked(current.show,current.episode) || localAudio)return;
 continuous=false;reset();toggle.disabled=false;message('Conexión con iVoox desactivada.');sync();
});
document.addEventListener('sintonauta-invalidate',()=>{continuous=false;reset();});
const logoutForm = document.getElementById('logout-form');
logoutForm.addEventListener('submit',()=>{
 continuous=false;
 clearSleepTimer();
 reset();
 current=null;
 queue=null;
 sync();
 if (webSession) {
  navigator.mediaSession.metadata=null;
  navigator.mediaSession.playbackState='none';
 }
},true);
logoutForm.addEventListener('formdata',event=>{
 saveProgress(true);
 if(bookmark && bookmark.updated > acknowledged){
  event.formData.set('point',JSON.stringify(bookmark));
  for (const [k,v] of Object.entries(RadioDownloads.fields(bookmark.episode))) event.formData.set(k,v);
 }
});
function timeLabel(n){n=Math.max(0,Math.floor(n||0));return (n>=3600?Math.floor(n/3600)+':':'')+String(Math.floor(n/60)%60).padStart(n>=3600?2:1,'0')+':'+String(n%60).padStart(2,'0')}

function clearSleepTimer() {
 clearTimeout(sleepTick);
 sleepUntil=0;
 document.dispatchEvent(new CustomEvent('sintonauta-sleep',{detail:0}));
 remainingLabel.hidden=true;
 sleepButton.title='Temporizador';
 sleepButton.classList.remove('sleep-active');
 sleepButton.setAttribute('aria-label','Temporizador');
 document.getElementById('sleep-clear').hidden=true;
}
function expireSleepTimer() {
 if(!sleepUntil || Date.now()<sleepUntil)return false;
 clearSleepTimer();
 if(isPodcast())pausePodcast('Temporizador finalizado · En pausa');
 return true;
}
function updateSleepClock() {
 clearTimeout(sleepTick);
 if(!sleepUntil || expireSleepTimer())return;
 const remaining=sleepUntil-Date.now();
 const time=timeLabel(Math.ceil(remaining/1000));
 remainingLabel.textContent='Tiempo restante · '+time; remainingLabel.hidden=false;
 sleepButton.title='Temporizador · '+time;
 sleepButton.setAttribute('aria-label','Temporizador activo. Tiempo restante: '+time+'. Cambiar o cancelar');
 sleepTick=setTimeout(updateSleepClock,Math.min(1000,remaining));
}
function startSleepTimer(minutes) {
 const deadline=Date.now()+minutes*60000;
 if(!Number.isSafeInteger(minutes)||minutes<=0||!Number.isSafeInteger(deadline)){
  sleepInput.setCustomValidity('Introduce un número válido de minutos.');
  sleepInput.reportValidity();
  return;
 }
 sleepUntil=deadline;
 document.dispatchEvent(new CustomEvent('sintonauta-sleep',{detail:minutes*60000}));
 sleepButton.classList.add('sleep-active');
 document.getElementById('sleep-clear').hidden=false;
 updateSleepClock();
 sleepDialog.close();
}
sleepButton.onclick=()=>{sleepInput.setCustomValidity('');sleepDialog.showModal()};
document.getElementById('sleep-close').onclick=()=>sleepDialog.close();
document.getElementById('sleep-clear').onclick=()=>{clearSleepTimer();sleepDialog.close()};
sleepDialog.querySelector('.sleep-presets').addEventListener('click',event=>{
 const button=event.target.closest('[data-minutes]');
 if(button)startSleepTimer(Number(button.dataset.minutes));
});
sleepInput.oninput=()=>sleepInput.setCustomValidity('');
document.getElementById('sleep-custom').onsubmit=event=>{
 event.preventDefault();startSleepTimer(sleepInput.valueAsNumber);
};
window.addEventListener('pageshow',updateSleepClock);
function skip(seconds){if(isPodcast()&&Number.isFinite(audio.duration))audio.currentTime=Math.max(0,Math.min(audio.duration,audio.currentTime+seconds))}
seek.oninput=()=>{if(isPodcast()&&Number.isFinite(audio.duration))audio.currentTime=Number(seek.value)};
document.getElementById('skip-back').onclick=()=>skip(-15);
document.getElementById('skip-forward').onclick=()=>skip(15);
function updateDuration(){
 if(!isPodcast() || !audio.getAttribute('src') || audio.readyState<1)return;
 const duration=audio.duration;
 if(pendingResume!==null){
  if(pendingResume>0){
   if(!Number.isFinite(duration) && !audio.seekable.length)return;
   try{audio.currentTime=Number.isFinite(duration)?Math.min(pendingResume,Math.max(0,duration-.1)):pendingResume}
   catch{return}
  }
  pendingResume=null;
 }
 if(Number.isFinite(duration) && duration>0){
  seek.max=duration;seek.disabled=false;
  document.getElementById('duration').textContent=timeLabel(duration);
 }
}
audio.addEventListener('loadedmetadata',()=>{if(isPodcast()){applyRate();updateDuration()}});
audio.addEventListener('durationchange',updateDuration);
audio.addEventListener('canplay',updateDuration);
audio.addEventListener('timeupdate',()=>{if(!isPodcast()||!audio.getAttribute('src'))return;expireSleepTimer();seek.value=audio.currentTime;miniProgress.value=Number.isFinite(audio.duration)&&audio.duration>0?audio.currentTime/audio.duration:0;document.getElementById('elapsed').textContent=timeLabel(audio.currentTime);if(Date.now()-lastSave>3000){saveProgress();lastSave=Date.now()}});
audio.addEventListener('pause',()=>saveProgress(true));
audio.addEventListener('seeked',()=>saveProgress(true));
window.addEventListener('pagehide',()=>saveProgress(true));
document.addEventListener('visibilitychange',()=>{updateSleepClock();if(document.hidden)saveProgress(true)});

function playable(episode){return !SN.banned(episode.show,episode)&&Boolean(episode.url)&&!episode.restricted}
function makeQueue(feed, id=null) {
 const history=id ? [id] : [];
 return {feed,played:new Set(history),history,cursor:history.length-1};
}
function playQueued(episode,startAt=null,play=true,historyIndex=null){
 const show=episode.show || queue.feed.show;
 queue.played.add(episode.id);
 if (historyIndex===null) {
  queue.history.splice(queue.cursor+1);
  queue.history.push(episode.id); queue.cursor=queue.history.length-1;
 } else queue.cursor=historyIndex;
 select({
  id:episode.id, show, showId:show.id, listId:queue.feed.listId || null, page:episode.page||1, name:episode.displayTitle||episode.title,
  region:show.name, short:show.short, color:show.color, logo:episode.photo||episode.image||show.logo,
  fallbackLogo:show.logo, web:episode.web, url:episode.url, type:'mp3', kind:'podcast', episode
 },play,startAt);
}
function randomEpisode(episodes){return episodes[Math.floor(Math.random()*episodes.length)]}
function publishedAt(episode){
 if(Number.isFinite(episode.publishedAt))return episode.publishedAt;
 // Old cached feeds may only have a UTC day. Undated entries follow the dated ones.
 const day=Date.parse(episode.date);
 return Number.isFinite(day)?day/1000:Number.MAX_SAFE_INTEGER;
}
function episodeStep(direction,choose=false) {
 if (!queue || !isPodcast()) return null;
 const source=queue.feed;
 const episodes=source.episodes.filter(e=>playable(e)&&(!source.listenQueue||!RPPrivacy.blocked(e.show||source.show,e)));
 if (shuffle && !source.listenQueue) {
  // Volver en aleatorio recorre lo escuchado. Avanzar recupera primero ese mismo recorrido.
  for(let i=queue.cursor+direction;i>=0 && i<queue.history.length;i+=direction) {
   const episode=episodes.find(e=>e.id===queue.history[i]);
   if (episode && episode.id!==current.id) return {episode,index:i};
  }
  if(direction<0) return null;
  const fresh=episodes.filter(e=>!queue.played.has(e.id));
  if(fresh.length) return {episode:choose ? randomEpisode(fresh) : fresh[0]};
  if(source.firstPage>1) return {load:'loadNewer'};
  return source.hasOlder ? {load:'loadOlder'} : null;
 }
 if (!source.playlist) episodes.reverse().sort((a,b)=>publishedAt(a)-publishedAt(b));
 const at=episodes.findIndex(e=>e.id===current.id);
 if (at<0) return null;
 const neighbor=episodes[at+direction];
 if (neighbor) return {episode:neighbor};
 if (direction<0 && source.hasOlder) return {load:'loadOlder'};
 if (direction>0 && source.firstPage>1) return {load:'loadNewer'};
 return null;
}
function currentItem() {
 if (!isPodcast()) return null;
 const resolved=current.resolved;
 const episode=current.episode || resolved?.episode || {id:current.id,title:current.name,page:current.offer?.page || 1,publishedAt:current.offer?.publishedAt};
 return {podcast:episode.show || resolved?.feed.show || current.show,episode};
}
function syncNavigation() {
 drawMode();
 const item=currentItem();
 locateButton.disabled=!item;
 const title=item?'Ver este episodio en '+item.podcast.name:'';
 locateButton.title=title;
 if (item) locateButton.setAttribute('aria-label',title+' · '+current.name);
 else locateButton.removeAttribute('aria-label');
 if (addButton) addButton.disabled=!item || !playable(item.episode);
 previousButton.disabled=!!navigationJob || !episodeStep(-1);
 nextButton.disabled=!!navigationJob || !episodeStep(1);
 document.dispatchEvent(new Event('radio-player-item'));
}
async function moveEpisode(direction,automatic=false) {
 if (navigationJob || !queue || (automatic && !continuous) || expireSleepTimer()) return;
 const source=queue.feed, token=generation;
 const job={}; navigationJob=job;
 const play=automatic || (continuous && !audio.paused);
 const stillCurrent=()=>navigationJob===job && token===generation && queue?.feed===source;
 try {
  let step=episodeStep(direction,true);
  while (step?.load) {
   syncNavigation(); message('Cargando episodios…');
   await source[step.load]();
   if (!stillCurrent() || expireSleepTimer()) return;
   step=episodeStep(direction,true);
  }
  if (step?.episode) {
   playQueued(step.episode,null,play,step.index);
  } else if (automatic) {
   continuous=false;
   message(current.episode?.preview?'Fin del adelanto · Episodio completo en iVoox':'Fin de la lista de episodios');
  } else if(stillCurrent()) {
   message(direction<0?'No hay un episodio anterior.':'No hay más episodios.');
  }
 } catch {
  if (stillCurrent()) {
   if (automatic) continuous=false;
   message('No se pudo cargar el archivo. Vuelve a pulsar para reintentar.');
  }
 } finally {
  if (navigationJob===job) navigationJob=null;
  syncNavigation();
 }
}
previousButton.onclick=()=>moveEpisode(-1);
nextButton.onclick=()=>moveEpisode(1);
locateButton.onclick=()=>{
 const item=currentItem();
 if(item) window.RadioPodcasts?.reveal(item.podcast,item.episode);
};
if (addButton) addButton.onclick=()=>{
 const item=currentItem();
 if (item && playable(item.episode)) window.RadioPodcastLibrary?.add(item.podcast,item.episode);
};
window.RadioPlayer={
 homeStations(){return [...stations.values()]},
 homeDuration(mark){
  if(!mark)return null;
  if(isPodcast()&&current.id===mark.episode&&current.showId===mark.show){
   const episode=current.episode||current.resolved?.episode;
   const total=(!current.offer&&audio.getAttribute('src')&&audio.readyState>=1?homeDurationSeconds(audio.duration):null)||homeDurationSeconds(episode?.duration);
   if(total)return total;
  }
  const ep=queue?.feed?.episodes?.find(e=>e.id===mark.episode&&(e.show?.id||queue.feed.show?.id)===mark.show);
  return homeDurationSeconds(mark.duration)||homeDurationSeconds(ep?.duration);
 },
 homePlayStation(id){const station=stations.get(id);if(station&&!station.policy&&!(current?.id===id&&!isPodcast()&&live.active))select(station)},
 homeListening(){
  if(!current)return null;
  if(!isPodcast())return live.phase==='playing'&&!current.policy?{kind:'radio',id:current.id,show:'',title:current.name,name:current.name,page:1,publishedAt:null}:null;
  if(current.offer||audio.paused||audio.seeking||audio.ended||audio.readyState<2||!Number.isFinite(audio.currentTime))return null;
  return {kind:'podcast',id:current.id,show:current.showId,title:current.name,name:current.region,page:current.page||1,publishedAt:current.episode?.publishedAt??null,position:audio.currentTime};
 },
 resumeHome(){
  if(!bookmark||bookmark.finished||!isPodcast()||current.id!==bookmark.episode||current.showId!==bookmark.show)return false;
  if(audio.paused||current.offer)playCurrent();return true;
 },
 get selectionVersion(){return generation},
 get feed(){return queue?.feed},
 get item(){return currentItem()},
 queueChanged(source){if(queue?.feed===source) syncNavigation()},
 get shuffle(){return shuffle},
 get bookmark(){return bookmark},
 episodePendingState(id){const p=pendingMarks.get(id);return p?(p.finished?(p.preview?'partial':'done'):p.position>0?'partial':null):null;},
 episodePendingProgress(id){const p=pendingMarks.get(id)||(bookmark?.episode===id?bookmark:null);return p?{position:p.finished&&p.duration?p.duration:p.position,duration:p.duration,finished:p.finished,preview:p.preview,at:p.updated}:null;},
 get episodeId(){return isPodcast()?current.id:null},
 get playing(){return isPodcast()&&!audio.paused},
 setIdlePodcast(inPodcasts,showName){
  if(current)return;
  document.getElementById('player-title').textContent=inPodcasts?(showName?'Elige un episodio':'Elige un podcast'):'Elige una emisora';
  document.getElementById('player-region').textContent=inPodcasts?(showName||'Podcasts'):'Sintonauta';
 },
 offerResume(show,mark,resolve){
  const choice={id:mark.episode,show,showId:show.id,name:mark.title,region:show.name,short:show.short,color:show.color,logo:show.logo,web:show.web,kind:'podcast',offer:mark,resolve};
  select(choice,false);
  Promise.resolve().then(()=>resolve(()=>current===choice)).then(result=>{
   if(current!==choice || !result) return;
   choice.resolved=result; queue=makeQueue(result.feed,result.episode.id); syncNavigation();
  }).catch(()=>{ /* El botón de reproducción permite reintentar la consulta. */ });
 },
 playEpisode(show,episode,feed={show,episodes:[episode]}){
  if(!playable(episode))return;
  if(isPodcast() && current.id===episode.id && !current.offer){
   if (queue?.feed.show.id===feed.show.id) queue.feed=feed;
   else queue=makeQueue(feed,episode.id);
   current.listId=feed.listId || null;
   if(audio.paused)playCurrent();else stop();
   return;
  }
  if (isPodcast() && queue?.feed.show.id===feed.show.id) queue.feed=feed;
  else queue=makeQueue(feed);
  const point=bookmark?.episode===episode.id && !bookmark.finished ? bookmark.position : null;
  playQueued(episode,point);
 },
 playList(feed){
  const options=feed.episodes.filter(e=>playable(e)&&(!feed.listenQueue||!RPPrivacy.blocked(e.show||feed.show,e)));
  if(!options.length)return;
  queue=makeQueue(feed);
  playQueued(shuffle&&!feed.listenQueue ? randomEpisode(options) : options[0]);
 }
};

toggle.onclick=()=>{if(!current)return;if(live.active || !audio.paused)stop();else playCurrent()};
grid.addEventListener('click', event => {
 const play = event.target.closest('.station-play');
 const station = play && !play.disabled && stations.get(play.closest('.station').dataset.id);
 if (station) {
  if(live.active && current?.id===station.id) stop();
  else select(station);
 }
});
audio.addEventListener('playing',()=>{if(!isPodcast())return;clearTimeout(timeout);if(expireSleepTimer()||!continuous){audio.pause();return}message(current.episode?.preview?'Reproduciendo adelanto':'Reproduciendo episodio');sync()});
audio.addEventListener('pause',sync);
if(audio.sintonautaStart)audio.addEventListener('play',sync);
audio.addEventListener('waiting',()=>{if(isPodcast()&&audio.src&&continuous)message('Cargando audio…')});
audio.addEventListener('error',()=>{if(isPodcast()&&audio.error&&audio.getAttribute('src'))fail('No se pudo conectar. Reintenta o abre la web oficial.')});
audio.addEventListener('ended',()=>{
 if(!isPodcast() || !audio.ended)return;
 saveProgress(true);
 moveEpisode(1,true);
 sync();
});
if(webSession){for(const [action,handler] of Object.entries({play:playCurrent,pause:stop,stop:stop,seekbackward:()=>skip(-15),seekforward:()=>skip(15),seekto:details=>{if(isPodcast()&&Number.isFinite(audio.duration))audio.currentTime=Math.max(0,Math.min(audio.duration,details.seekTime))}})){try{navigator.mediaSession.setActionHandler(action,handler)}catch{}}}
const search=document.getElementById('station-search');
let category='Todas';

function filter(){
 let count=0;
 for(const card of grid.children){const station=stations.get(card.dataset.id);const visible=RadioFilters.matches(station,category,search.value);card.hidden=!visible;if(visible)count++}
 document.getElementById('results-count').textContent=`${count} de ${stations.size} emisoras`;
 document.getElementById('empty-results').hidden=count!==0;
 document.getElementById('empty-title').textContent=stations.size?'No hay emisoras con esos filtros':'Tu dial está vacío';
 document.getElementById('empty-hint').textContent=stations.size?'Prueba otro nombre o selecciona otra categoría.':'Elige una emisora del catálogo para empezar.';
 document.getElementById('clear-filters').hidden=!stations.size;
 document.getElementById('directory-from-empty').textContent=stations.size?'Buscar en España':'Añadir emisora';
 document.querySelectorAll('.category').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.category===category)));
 grid.dispatchEvent(new Event('dialfilter'));
}
search.addEventListener('input',filter);
document.querySelectorAll('.category').forEach(b=>b.onclick=()=>{category=b.dataset.category;filter()});
document.getElementById('clear-filters').onclick=()=>{category='Todas';search.value='';filter();search.focus()};
function checkImages(){
 grid.querySelectorAll('.station-image[data-station-art]').forEach(img=>{
  if(!img.dataset.snArt)RPPrivacy.artwork(img,img.dataset.stationArt);
 });
}
grid.addEventListener('error', event => {
 if(event.target.classList?.contains('station-image')) event.target.hidden=true;
}, true);
function clearRadioSelection(){
 reset();
 current=null;
 store.set('station','');
 toggle.disabled=true;
 const logo=document.getElementById('player-logo');
 logo.textContent='◉';
 logo.style.removeProperty('background');
 document.getElementById('player-title').textContent='Elige una emisora';
 document.getElementById('player-region').textContent='TU RADIO';
 const web=document.getElementById('official');
 web.hidden=true;
 web.removeAttribute('href');
 if(webSession) navigator.mediaSession.metadata=null;
 message('Lista para escuchar');
}
let changing=false;
function applyDial(updated, html) {
 const nodes=new Map([...grid.children].map(card=>[card.dataset.id, card]));
 const nextIds=new Set(updated.map(s=>s.id));
 if(current && !isPodcast() && !nextIds.has(current.id)) clearRadioSelection();
 for(const [id,card] of nodes) if(!nextIds.has(id)) card.remove();
 let incoming;
 updated.forEach((s,index)=>{
  let card=nodes.get(s.id);
  if(!card || JSON.stringify(stations.get(s.id))!==JSON.stringify(s)){
   if(!incoming){
    const template=document.createElement('template');
    template.innerHTML=html;
    incoming=new Map([...template.content.children].map(node=>[node.dataset.id,node]));
   }
   const replacement=incoming.get(s.id);
   if(card) card.replaceWith(replacement);
   card=replacement;
  }
  if(grid.children[index]!==card) grid.insertBefore(card, grid.children[index] || null);
 });
 stations.clear();
 for(const s of updated) stations.set(s.id,s);
 filter();
 checkImages();
 sync();
}
async function request(url, options){
 let response;
 try {response=await fetch(url,options)}
 catch(err){if(err.name==='AbortError') throw err;throw new Error('No se pudo conectar con Sintonauta. Vuelve a intentarlo.')}
 const data=await response.json().catch(()=>null);
 if(data && Array.isArray(data.stations) && typeof data.cards==='string') applyDial(data.stations,data.cards);
 if(!response.ok || !data) throw new Error(data?.error || 'Sintonauta no pudo completar la solicitud. Vuelve a intentarlo.');
 return data;
}
window.RadioDial = {
 has(id){return stations.has(id)},
 saved(){return [...stations.values()].filter(s => s.id.startsWith('rb-'))},
 get busy(){return changing},
 request,
 async edit(action,fields){
  if(changing) throw new Error('Espera a que se guarde el cambio anterior.');
  changing=true;
  grid.setAttribute('aria-busy','true');
  grid.dispatchEvent(new Event('dialbusy'));
  try {
   const body=new URLSearchParams({...fields,csrf:document.getElementById('directory-dialog').dataset.csrf});
   return await request('index.php?directory='+action,{method:'POST',body});
  } finally {
   changing=false;
   grid.setAttribute('aria-busy','false');
   grid.dispatchEvent(new Event('dialbusy'));
  }
 },
 reveal(id){
  const card = [...grid.children].find(node => node.dataset.id === id);
  if(!card) return;
  if(card.hidden){category='Todas';search.value='';filter()}
  card.style.scrollMarginTop=(document.querySelector('.dial-tools').offsetHeight+12)+'px';
  (card.querySelector('.station-play').disabled ? card.querySelector('.station-handle') : card.querySelector('.station-play')).focus({preventScroll:true});
  card.scrollIntoView({block:'start'});
 }
};
checkImages();
filter();
const previous=stations.get(store.get('station'));if(previous)select(previous,false);
})();
