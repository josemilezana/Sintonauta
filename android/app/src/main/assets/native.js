(() => {
    'use strict';
    if (window !== window.top || !window.SintonautaPort || window.SintonautaRadioNativa) return;
    window.SnNativeMeterVersion=1;
    const port = window.SintonautaPort;
    const send = data => port.postMessage(JSON.stringify(data));
    // DEV only on the native side: clear selections/requests on logout or policy invalidation.
    document.addEventListener('sintonauta-invalidate',()=>port.postMessage('car-invalidate'));
    document.addEventListener('submit',e=>{if(e.target.id==='logout-form')port.postMessage('car-logout');},true);
    const carReady=()=>{if(document.getElementById('station-data')&&document.getElementById('logout-form'))port.postMessage('car-ready');};
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',carReady,{once:true});else carReady();
    let serial = 0;
    const prefix = 'live-'+Date.now().toString(36)+'-'+Math.random().toString(36).slice(2)+'-';
    const make = (audio,notify) => {
        let request=null, phase=null, timer=0, station='';
        function progress(state) {
            phase=state;
            window.SintonautaLive=!!request;
            const labels={opening:'Conectando…',offline:'Sin conexión · buscando red',
                playing:'En directo',reopening:'Reconectando con '+station+'…',
                backoff:'Reconectando con '+station+'…',manual:'No se pudo iniciar la radio. Pulsa Reintentar.',
                stopped:'Detenida · Al reproducir volverás al directo'};
            notify(labels[phase] || 'Conectando…');
        }
        window.SintonautaEstado = state => {
            if (!request || state.id!==request) return;
            clearTimeout(timer);
            if (state.phase==='stopped' || state.phase==='manual') request=null;
            progress(state.phase);
        };
        function cancel(){
            const previous=request;
            request=null;phase=null;window.SintonautaLive=false;clearTimeout(timer);
            if (!previous) return false;
            send({cmd:'stop', id:previous});
            return true;
        }
        function start(s){
            cancel();
            station=s.name;
            const sources=[s,s.alternate].filter((v,i)=> v && /^https:\/\//i.test(v.url) && (!i||v.url!==s.url))
                .map(v=>({url:v.url,hls:v.type==='hls'}));
            if (!sources.length) {progress('manual');return;}
            const id=request=prefix+(++serial);
            document.dispatchEvent(new CustomEvent('sn-native-track',{detail:{job:id,record:{kind:'radio',id:s.id,show:'',title:s.name,name:s.name,page:1,publishedAt:null}}}));
            progress('opening');
            timer=setTimeout(()=>{if(request===id){cancel();progress('manual');}},12000);
            send({cmd:'play',id,name:station,sources,volume:audio.volume});
        }
        audio.addEventListener('volumechange',()=>{if(request)send({cmd:'volume',id:request,volume:audio.volume});});
        document.addEventListener('visibilitychange',()=>{
            if(!document.hidden && request)send({cmd:'state',id:request});
        });
        document.addEventListener('sintonauta-invalidate',cancel);
        document.addEventListener('submit',e=>{if(e.target.id==='logout-form')cancel();},true);
        window.addEventListener('pagehide',()=>{if(cancel())progress('stopped');});
        return {start,cancel,get active(){return !!request;},get phase(){return phase;}};
    };
    window.SintonautaRadioNativa=make;
    // Compatibilidad con la web ya publicada, que asigna su fábrica antes de iniciar app.js.
    Object.defineProperty(window,'createRadioLive',{configurable:true,get:()=>make,set:()=>{}});
})();
