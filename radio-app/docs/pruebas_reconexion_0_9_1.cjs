// Ejecutar con node --test docs/pruebas_reconexion_0_9_1.cjs desde radio-app.
'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const vm = require('node:vm');
const script = readFileSync(join(__dirname, '../assets/radio-live.js'), 'utf8');
const station = {name:'Radio 3', url:'https://radio.example/uno', type:'audio', alternate:{url:'https://radio.example/dos', type:'audio'}};
const other = {name:'SER', url:'https://ser.example/directo', type:'audio'};

function fixture(fetch) {
    let now = 0, serial = 0;
    const timers = new Map(), opens = [], labels = [], engines = [];
    const window = new EventTarget(), document = new EventTarget();
    const navigator = {onLine:true, connection:new EventTarget()};
    function advance(ms) {
        const end = now + ms;
        while (timers.size) {
            const [id, task] = [...timers].sort((a,b) => a[1].at-b[1].at)[0];
            if (task.at > end) break;
            now = task.at; timers.delete(id); task.fn();
        }
        now = end;
    }
    class Audio extends EventTarget {
        constructor() {super(); this.load();}
        set src(url) {this.url=url; opens.push([now,url]);}
        load() {this.paused=true; this.currentTime=0; this.ended=false; this.error=null; this.readyState=0;}
        removeAttribute() {this.url=null;}
        play() {this.paused=false; this.readyState=3; return Promise.resolve();}
        pause() {this.paused=true; this.dispatchEvent(new Event('pause'));}
        canPlayType() {return '';}
        tick(seconds) {this.currentTime+=seconds; this.dispatchEvent(new Event('timeupdate'));}
        fail() {this.error={code:2}; this.dispatchEvent(new Event('error'));}
    }
    class Hls {
        static Events = {MANIFEST_PARSED:'manifest', ERROR:'error'};
        static isSupported() {return true;}
        constructor() {this.listeners={}; engines.push(this);}
        on(event,fn) {this.listeners[event]=fn;}
        loadSource(url) {opens.push([now,url]);}
        attachMedia() {}
        destroy() {this.destroyed=true;}
    }
    window.Hls=Hls;
    vm.runInNewContext(script, {window,document,navigator,fetch,location:{protocol:'https:'},Hls,AbortController,
        Date:{now:()=>now},setTimeout:(fn,delay)=>{const id=++serial;timers.set(id,{fn,at:now+delay});return id;},clearTimeout:id=>timers.delete(id)});
    const audio = new Audio(), live = window.createRadioLive(audio,label=>labels.push(label));
    function net(on) {navigator.onLine=on; window.dispatchEvent(new Event(on?'online':'offline'));}
    return {navigator,audio,live,advance,net,opens,labels,engines,window,document,timers,suspend:ms=>{now+=ms;}};
}

test('Los errores consecutivos alternan señales a los 3, 10, 30 y 60 s y mantienen los reintentos', () => {
    const {live,audio,advance,opens,timers,net} = fixture(); live.start(station);
    for (const delay of [3000,10000,30000,60000]) {
        audio.fail(); const count=opens.length; advance(delay-1); assert.equal(opens.length,count); advance(1);
        assert.equal(opens.length,count+1);
    }
    audio.fail(); assert.equal(live.phase,'backoff'); assert.equal(timers.size,1);
    assert.deepEqual(opens,[[0,station.url],[3000,station.alternate.url],[13000,station.url],[43000,station.alternate.url],[103000,station.url]]);
    advance(59999);assert.equal(opens.length,5);advance(1);assert.equal(opens.length,6);
    audio.fail();advance(60000);assert.equal(opens.length,7);
    live.cancel();net(false); net(true); advance(180000); assert.equal(opens.length,7);
    live.start(station); assert.equal(opens.at(-1)[1],station.url); assert.equal(live.phase,'opening');
});

test('El reloj distingue un corte breve de un directo bloqueado aunque no llegue ningún evento', () => {
    const {live,audio,advance,opens} = fixture(); live.start(other); audio.tick(.2); advance(4500); audio.tick(.4);
    advance(5999); assert.equal(opens.length,1); advance(1); assert.equal(opens.length,2); assert.equal(live.phase,'reopening');
    assert.ok(opens.every(([,url])=>url===other.url));
});

test('Una emisión intermitente no reinicia el presupuesto hasta sumar 12 s de avance', () => {
    const {live,audio,advance,opens}=fixture();live.start(station); audio.fail();advance(3000);audio.tick(800);
    advance(1000); audio.tick(.8);audio.fail();advance(9999);assert.equal(opens.length,2);advance(1);audio.tick(900);
    for(let i=0;i<13;i++){advance(1000);audio.tick(1);}
    audio.fail();advance(3000);assert.equal(opens.length,4);
});

test('Sin red no se abren fuentes ni se gastan intentos, al volver se abre una sola vez', () => {
    const {live,net,opens,timers,advance,window}=fixture();net(false);live.start(station);advance(3600000);
    assert.equal(live.phase,'offline');assert.equal(timers.size,1);assert.equal(opens.length,0);
    net(true);window.dispatchEvent(new Event('pageshow'));net(true);assert.equal(opens.length,1);
    net(false);live.cancel();net(true);advance(3600000);assert.equal(opens.length,1);
});

test('Una pausa externa intencionada y un cambio de emisora cancelan lo anterior', () => {
    const {live,audio,advance,opens,labels}=fixture();live.start(station);audio.tick(1);audio.pause();advance(90000);
    assert.equal(live.active,false);assert.equal(opens.length,1);
    live.start(station);audio.fail();live.start(other);audio.tick(1);advance(3500);
    assert.equal(opens.at(-1)[1],other.url);assert.equal(opens.length,3);assert.equal(labels.at(-1),'En directo');
});

test('Al reactivarse la página se comprueba el reloj sin reconectar un directo que ha seguido avanzando', () => {
    const {live,audio,suspend,document,advance,opens}=fixture();live.start(station);audio.tick(1);
    suspend(20000);audio.currentTime+=20;document.dispatchEvent(new Event('resume'));assert.equal(opens.length,1);
    suspend(20000);document.dispatchEvent(new Event('visibilitychange'));advance(0);assert.equal(opens.length,2);
});

test('Error fatal de HLS, manifiesto antiguo y promesa tardía no recuperan una emisora descartada', async () => {
    const {live,audio,engines,advance,opens}=fixture();live.start({...station,type:'hls'});
    const old=engines[0];old.listeners.error(null,{fatal:false});assert.equal(live.phase,'opening');
    old.listeners.error(null,{fatal:true});assert.equal(old.destroyed,true);advance(3000);
    const original=audio.play;let reject;audio.play=()=>new Promise((_,no)=>{reject=no;});live.start(other);
    live.cancel();audio.play=original;live.start(other);old.listeners.manifest();old.listeners.error(null,{fatal:true});reject(new Error());await Promise.resolve();
    assert.equal(live.phase,'opening');assert.equal(opens.at(-1)[1],other.url);
});

test('Un directo sin primer audio vence y el bloqueo de reproducción exige un gesto', async () => {
    const {live,audio,advance,opens,timers}=fixture();live.start(other);advance(19999);assert.equal(live.phase,'opening');advance(1);assert.equal(live.phase,'backoff');
    audio.play=()=>Promise.reject(Object.assign(new Error(),{name:'NotAllowedError'}));advance(3000);await Promise.resolve();
    assert.equal(live.phase,'manual');assert.equal(timers.size,0);assert.equal(opens.length,2);
});

test('HLS nativo conserva su transporte y el fin del directo da paso a la reserva', () => {
    const {live,audio,engines,advance,opens}=fixture(); audio.canPlayType=()=>'maybe';live.start({...station,type:'hls'});
    assert.equal(engines.length,0);assert.equal(opens[0][1],station.url);audio.tick(1);
    audio.ended=true;audio.dispatchEvent(new Event('ended'));advance(3000);assert.equal(opens.at(-1)[1],station.alternate.url);
});

test('Una pausa del navegador con el búfer vacío sigue el plazo del directo bloqueado', () => {
    const {live,audio,advance,opens}=fixture();live.start(station);audio.tick(1);audio.readyState=1;audio.pause();
    assert.equal(live.active,true);advance(6000);assert.equal(opens.at(-1)[1],station.alternate.url);
});

test('Online adelanta una espera pendiente cuando el navegador omitió el aviso offline', () => {
    const {live,audio,advance,net,opens}=fixture();live.start(station);audio.fail();advance(200);
    net(true);net(true);assert.equal(opens.length,2);assert.equal(opens.at(-1)[0],200);
    advance(3000);assert.equal(opens.length,2);
});

test('Una página congelada conserva la intención de escuchar hasta que el navegador la reactiva', () => {
    const {live,audio,document,net,opens,timers,advance}=fixture();live.start(station);audio.tick(1);
    document.dispatchEvent(new Event('freeze'));audio.pause();assert.equal(live.active,true);assert.equal(timers.size,0);
    net(false);net(true);advance(60000);assert.equal(opens.length,1);
    document.dispatchEvent(new Event('resume'));assert.equal(opens.length,2);
    document.dispatchEvent(new Event('freeze'));live.cancel();document.dispatchEvent(new Event('resume'));assert.equal(opens.length,2);
});

test('Regresa la cobertura con la página oculta y sin evento online',()=>{
 const {navigator,document,live,net,opens,advance}=fixture();
 live.start(other);document.hidden=true;net(false);advance(120000);
 navigator.onLine=true;advance(15000);
 assert.equal(opens.length,2);assert.equal(live.phase,'reopening');
});
const icon={ok:true,headers:{get:()=> 'image/svg+xml'}};
const flush=()=>new Promise(resolve=>setImmediate(resolve));
test('El detector del sistema queda en falso, pero el mismo origen ya responde', async()=>{
 let calls=0;
 const {live,net,advance,opens,audio}=fixture(async(url,opts)=>{
    calls++;assert.match(url,/^assets\/icon\.svg/);assert.equal(opts.credentials,'omit');return icon;
 });
 net(false);live.start(station);advance(5000);await flush();
 assert.equal(calls,1);assert.equal(opens.length,1);audio.tick(1);
 advance(2500);audio.tick(1);advance(3500);assert.equal(live.phase,'playing');
});
test('Una comprobación pendiente no revive una emisora detenida',async()=>{
 let done;
 const {live,net,advance,opens,timers}=fixture(()=>new Promise(r=>done=r));
 live.start(station);net(false);advance(5000);live.cancel();done(icon);await flush();
 advance(180000);assert.equal(opens.length,1);assert.equal(timers.size,0);
});
test('Una respuesta de portal cautivo no acredita cobertura',async()=>{
 const {live,net,advance,opens}=fixture(async()=>({ok:true,headers:{get:()=> 'text/html'}}));
 net(false);live.start(station);advance(5000);await flush();assert.equal(live.phase,'offline');
 assert.equal(opens.length,0);net(true);assert.equal(opens.length,1);
});
test('Vuelve la red después de una congelación sin avisos de red',()=>{
 const {navigator,document,live,net,advance,opens}=fixture();
 live.start(station);net(false);document.dispatchEvent(new Event('freeze'));advance(180000);
 navigator.onLine=true;document.dispatchEvent(new Event('resume'));assert.equal(opens.length,2);
});
test('La pérdida de datos no deja dos reintentos activos tras el cambio de emisora',async()=>{
 let finish;const {live,net,advance,opens,timers}=fixture(()=>new Promise(r=>finish=r));
 live.start(station);net(false);advance(5000);live.start(other);net(true);finish(icon);await flush();
 assert.equal(opens.length,2);assert.equal(opens.at(-1)[1],other.url);assert.equal(timers.size,1);
});
