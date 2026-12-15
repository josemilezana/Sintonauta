// SPDX-License-Identifier: AGPL-3.0-only
// Only the two episode elements are adapted. The live player uses its own bridge.
(() => {
    'use strict';
    if (window !== window.top || !window.SintonautaPort || window.SintonautaEpisodio) return;
    const byId = id => document.getElementById(id);
    const port = window.SintonautaPort;
    const send = q => port.postMessage(JSON.stringify(q));
    const prefix = 'ep-'+Date.now().toString(36)+'-'+Math.random().toString(36).slice(2)+'-';
    function install(){
        if(window.SintonautaEpisodio)return;
        const el=byId('audio') || byId('offline-audio');
        if(!el)return;
        const offline=el.id==='offline-audio';
        // On hosted releases 0.9.10–12 app.js also registers pause/stop on
        // Chromium's MediaSession. Android is the sole transport owner in the APK.
        // Leave standalone browsers, the PWA and other origins alone.
        window.SintonautaTransporteNativo=true;
        if(!offline && 'mediaSession' in navigator){
            try{
                Object.defineProperty(navigator,'mediaSession',{
                    configurable:true,
                    value:{metadata:null,playbackState:'none',setActionHandler(){}}
                });
            }catch{}
        }
        const causes={
            P1:'Pausa en la aplicación',P2:'Control multimedia',P3:'Otra fuente de audio',
            P4:'Salida de audio desconectada',P5:'Temporizador finalizado',
            P6:'Pausa del reproductor',P7:'Interrupción temporal',P8:'Audio no disponible'
        };
        function explain(code){
            const status=byId('status');
            if(offline || !status || !Object.prototype.hasOwnProperty.call(causes,code))return;
            status.textContent=code+' · '+causes[code];
            status.title=status.textContent;
        }
        const emit=name=>el.dispatchEvent(new Event(name));
        const clamp=(n,lo,hi)=>Math.max(lo,Math.min(hi,n));
        let serial=0, seq=0, id='', after='', file=null, src='', paused=true, ended=false, ready=false;
        let rate=1, pos=0, duration=NaN, error=null, deadline=0, announced=false, startHint=null;
        const remaining=()=>Math.max(0,deadline-Date.now());
        const command=(cmd,value=0)=>{if(id&&!ended)send({cmd,id,value,seq:++seq});};
        function release(){
            if(id && !ended)send({cmd:'stop',id});
            id='';file=null;src='';paused=true;ended=false;ready=false;
            error=null;duration=NaN;pos=0;announced=false;seq=0;
        }
        function close(){
            if(id && !paused)emit('timeupdate');
            if(after)send({cmd:'stop',id:after});
            after='';deadline=0;
            const was=!paused;
            release();if(was)emit('pause');
        }
        function timer(ms){
            deadline=ms>0?Date.now()+ms:0;
            command('timer',remaining());
        }
        // Older hosted versions do not emit the explicit sleep event.
        const explicit=()=>!!byId('audio')?.hasAttribute('data-native-timer');
        document.addEventListener('click',e=>{
            if(explicit())return;
            const b=e.target.closest?.('#sleep-dialog [data-minutes]');
            if(b)timer(Number(b.dataset.minutes)*60000);
            if(e.target.closest?.('#sleep-clear'))timer(0);
        },true);
        document.addEventListener('submit',e=>{
            if(explicit() || e.target.id!=='sleep-custom')return;
            const minutes=byId('sleep-minutes').valueAsNumber;
            if(Number.isSafeInteger(minutes)&&minutes>0)timer(minutes*60000);
        },true);
        document.addEventListener('sintonauta-sleep',e=>timer(e.detail));
        document.addEventListener('radio-player-change',()=>{
            if(window.SintonautaLive)deadline=0;
        });
        document.addEventListener('sintonauta-invalidate',close);
        window.addEventListener('pagehide',close);
        document.addEventListener('visibilitychange',()=>{
            if(!document.hidden && id)send({cmd:'state',id});
        });
        document.addEventListener('submit',e=>{
            if(e.target.id==='logout-form')close();
        });
        el.addEventListener('volumechange',()=>command('volume',el.muted?0:el.volume));
        function pause(){
            if(paused)return;
            paused=true;announced=false;
            command('pause');emit('pause');
        }
        function problems(){
            if(id)send({cmd:'stop',id});
            id='';paused=true;announced=false;error={code:2};
            if(offline)byId('offline-status').textContent='No se pudo abrir el audio guardado. Vuelve a elegirlo.';
            emit('error');
        }
        async function play(){
            if(!src)throw new Error('Elige un episodio.');
            const selected=window.RadioPlayer?.item;
            if(window.SN && !offline && window.SN.banned(selected?.podcast,{...selected?.episode,url:src})){problems();return;}
            if(!src.startsWith('blob:') && window.RPSource?.host(src) && !window.RPPrivacy?.allowed()){problems();return;}
            if(deadline && !remaining()){deadline=0;pause();return;}
            if(id && !ended){
                if(paused){paused=false;command('resume');emit('play');}
                return;
            }
            if(ended){pos=0;ended=false;}
            const item=window.RadioPlayer?.item;
            if(!offline && item && window.RPPrivacy?.blocked(item.podcast,item.episode) && !src.startsWith('blob:')){
                problems();return;
            }
            const request=id=prefix+(++serial);
            paused=false;announced=false;ready=false;error=null;seq=0;
            const title=byId(offline?'offline-status':'player-title')?.textContent || 'Episodio';
            const show=byId('player-region')?.textContent || 'Sintonauta · Podcasts';
            emit('play');
            try{
                if(src.startsWith('blob:')){
                    if(!src.startsWith('blob:'+location.origin+'/'))throw new Error();
                    const blob=await (await fetch(src)).blob();
                    if(request!==id)return;
                    if(!blob.size)throw new Error();
                    file=blob;
                } else if(!/^https:\/\//i.test(src))throw new Error();
                if(request!==id)return;
                // Commands issued while a saved episode was opening are included in this request.
                seq=0;
                if(paused){id='';return;}
                if(deadline && !remaining()){id='';deadline=0;pause();return;}
                if(!offline&&item?.podcast&&item?.episode){const p=item.podcast,e=item.episode;
                    document.dispatchEvent(new CustomEvent('sn-native-track',{detail:{job:id,record:{kind:'podcast',id:e.id,show:p.id,title:e.title,name:p.name,page:e.page||1,publishedAt:e.publishedAt??null}}}));}
                send({cmd:'episode',id,after,local:!!file,bytes:file?.size||0,url:file?'':src,
                    title:title.slice(0,160),show:show.slice(0,160),rate,volume:el.muted?0:el.volume,
                    ms:Math.round(pos*1000),timer:remaining()});
                after='';
            }catch{if(request===id)problems();}
        }
        // The native data source asks only for ranges of the blob selected by RadioDownloads.
        window.SintonautaBloque=async(key,n,offset,count)=>{
            if(id!==key || !file)return;
            let data='';
            try{
                if(offset<0 || count<=0 || count>98304 || offset+count>file.size)throw new Error();
                const bytes=new Uint8Array(await file.slice(offset,offset+count).arrayBuffer());
                let s='';
                for(let i=0;i<bytes.length;i+=8192)s+=String.fromCharCode(...bytes.subarray(i,i+8192));
                data=btoa(s);
            }catch{}
            if(id===key)send({cmd:'block',id,n,data});
        };
        window.SintonautaEpisodio=q=>{
            if(!id || q.id!==id)return;
            if(q.event==='error'){
                if(q.ready && !ended){pos=q.ms/1000;emit('timeupdate');}
                problems();return;
            }
            if(q.event==='stopped'){
                if(!ended && q.ready){pos=q.ms/1000;emit('timeupdate');}
                id='';paused=true;announced=false;emit('pause');return;
            }
            if(q.seq<seq && !q.ended && q.event!=='sleep')return;
            const request=id;
            const length=q.duration>0?q.duration/1000:NaN;
            const changed=Number.isFinite(length) && length!==duration;
            if(changed)duration=length;
            if(q.ready){
                pos=q.ms/1000;
                if(!ready){ready=true;emit('loadedmetadata');}
                if(changed)emit('durationchange');
            }
            if(request!==id)return;
            if(q.ended){
                if(ended)return;
                ended=true;paused=true;announced=false;after=id;
                emit('ended');return;
            }
            if(q.event==='sleep'){
                deadline=0;paused=true;announced=false;emit('pause');
                if(!offline){
                    byId('sleep-clear')?.click();
                    if(byId('status'))byId('status').textContent='Temporizador finalizado · En pausa';
                }
            }else if(q.paused && !paused){
                paused=true;announced=false;emit('pause');
                if(!offline && byId('status'))byId('status').textContent='En pausa · Puedes continuar aquí';
            }else if(!q.paused && paused){
                // Resume requested by headset/lock screen. Restore the web queue's play flag too.
                if(!offline && byId('toggle'))byId('toggle').click();
                else paused=false;
            }
            if(q.reason && (q.paused || q.reason==='P7'))explain(q.reason);
            if(q.reason==='P7')announced=false;
            if(q.event==='seeked')emit('seeked');
            if(q.ready)emit('timeupdate');
            if(request!==id || paused)return;
            if(q.playing && !announced){
                announced=true;emit('playing');
                const status=byId('status');
                if(!offline && request===id && !paused && status && status.textContent.startsWith('Reproduciendo')){
                    status.textContent='Android · '+status.textContent;
                    status.title=status.textContent;
                }
            }
            else if(q.event==='waiting' || q.event==='buffering'){announced=false;emit('waiting');}
        };
        const attr=el.getAttribute.bind(el), remove=el.removeAttribute.bind(el);
        Object.defineProperties(el,{
            src:{get:()=>src,set:value=>{
                release();src=String(value);
                const mark=window.RadioPlayer?.bookmark;
                if(startHint!==null)pos=startHint;
                else if(mark?.episode && mark.episode===window.RadioPlayer?.episodeId && !mark.finished)pos=Number(mark.position)||0;
                startHint=null;
            }},
            currentSrc:{get:()=>src},
            readyState:{get:()=>ready?4:0},
            paused:{get:()=>paused},ended:{get:()=>ended},error:{get:()=>error},
            currentTime:{get:()=>pos,set:value=>{
                if(!Number.isFinite(value))return;
                pos=clamp(value,0,Number.isFinite(duration)?duration:Number.MAX_SAFE_INTEGER);
                command('seek',Math.round(pos*1000));
            }},
            duration:{get:()=>duration},
            seekable:{get:()=>({length:ready?1:0})},
            playbackRate:{get:()=>rate,set:value=>{
                const v=clamp(Number(value)||1,.5,1.5);
                if(rate!==v){rate=v;command('rate',rate);}
            }},
            play:{value:play},pause:{value:pause},load:{value:()=>{}},
            getAttribute:{value:k=>k==='src'?src||null:attr(k)},
            removeAttribute:{value:k=>{if(k==='src'){release();startHint=null;}else remove(k);}},
            sintonautaStart:{value:n=>{startHint=Math.max(0,Number(n)||0);}}
        });
        if(offline){
            // The browser's own transport buttons operate on a different decoder.
            el.controls=false;
            const row=document.createElement('p'), button=document.createElement('button'), slider=document.createElement('input');
            button.className='quiet';button.type='button';slider.type='range';slider.min=0;
            slider.setAttribute('aria-label','Posición del episodio');
            row.hidden=true;row.append(button,slider);el.after(row);
            function draw(){
                row.hidden=!src;button.textContent=paused?'Reproducir':'Pausar';
                slider.disabled=!Number.isFinite(duration);slider.max=duration||1;slider.value=pos;
            }
            for(const type of ['play','pause','timeupdate','ended','error'])el.addEventListener(type,draw);
            slider.onchange=()=>{el.currentTime=Number(slider.value);};
            button.onclick=()=>{if(paused)play();else pause();};
        }
    }
    // Register before the page's deferred player scripts, including v0.9.10 and v0.9.11.
    if(document.readyState!=='loading')install();
    document.addEventListener('readystatechange',install);
    document.addEventListener('DOMContentLoaded',install,{once:true});
})();
