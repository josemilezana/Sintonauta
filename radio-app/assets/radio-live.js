'use strict';

// El elemento de audio es compartido con los podcasts. Solo se toma posesión
// de él después de que el oyente pida escuchar una emisora.
window.createRadioLive = function (audio, notify) {
    const delays = [3000, 10000, 30000, 60000];
    const startupMs = 20000, stallMs = 6000, stableMs = 12000;
    let session = null, frozen = false;
    if (typeof window.SintonautaRadioNativa === 'function')
        return window.SintonautaRadioNativa(audio, notify);


    function state(job, phase, label) {
        job.phase = phase;
        notify(label);
    }

    function disconnect(job) {
        clearTimeout(job.timer);
        clearProbe(job);
        const stream = job.stream;
        job.stream = null;
        if (!stream) return;
        stream.events.abort();
        if (stream.hls) stream.hls.destroy();
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
    }

    function cancel() {
        if (!session) return false;
        const job = session;
        session = null;
        disconnect(job);
        return true;
    }

    function wakeAt(job, deadline) {
        clearTimeout(job.timer);
        if (frozen) return;
        const timer = setTimeout(() => {
            if (session === job && job.timer === timer) check();
        }, Math.max(0, deadline - Date.now()));
        job.timer = timer;
    }

    // onLine es una pista. Puede permanecer a false tras salir de un túnel.
    // Una sola comprobación pendiente por sesión, sin cookies ni datos de usuario.
    function offline(job) {
        disconnect(job);
        job.reachable = false;
        job.nextProbe = Date.now() + (job.probed ? 15000 : 5000);
        state(job, 'offline', 'Sin conexión · buscando red');
        wakeAt(job, job.nextProbe);
    }

    function probe(job) {
        if (job.probe || frozen) return;
        job.probed = true;
        if (typeof fetch !== 'function') { offline(job); return; }
        const ctrl = job.probe = new AbortController();
        const limit = setTimeout(() => ctrl.abort(), 6500);
        job.deadline = limit;
        fetch('assets/icon.svg?red=' + Date.now(), {cache:'no-store', credentials:'omit',
            redirect:'error', referrerPolicy:'no-referrer', signal:ctrl.signal})
            .then(r => r.ok && /image\/svg/i.test(r.headers.get('Content-Type') || ''))
            .catch(() => false).then(ok => {
                clearTimeout(limit);
                if (session !== job || job.probe !== ctrl || frozen) return;
                job.probe = null;
                if (ok || navigator.onLine) { job.reachable = true; open(job, true); }
                else offline(job);
            });
    }
    function clearProbe(job) {
        const ctrl = job.probe;
        job.probe = null;
        clearTimeout(job.deadline);
        ctrl?.abort();
    }

    function manual(job, label) {
        disconnect(job);
        state(job, 'manual', label);
    }

    function failure(job, since = Date.now()) {
        if (!navigator.onLine) { offline(job); return; }
        disconnect(job);
        job.retryAt = since + delays[Math.min(job.tries, delays.length - 1)];
        state(job, 'backoff', 'Reconectando con ' + job.station.name + '…');
        wakeAt(job, job.retryAt);
    }

    function sample(job, stream, now) {
        const pos = audio.currentTime;
        if (audio.paused || audio.ended || audio.readyState < 2 || !Number.isFinite(pos)) return;
        if (pos < stream.position) stream.position = pos;
        if (pos - stream.position < 0.05) return;
        const advance = (pos - stream.position) * 1000;
        // Un salto en la línea de tiempo de HLS no equivale a minutos de escucha.
        if (job.phase === 'playing') stream.playedMs += Math.max(0, Math.min(advance, now - stream.lastAdvance));
        stream.position = pos;
        stream.lastAdvance = now;
        if (stream.playedMs >= stableMs) job.tries = 0;
        if (job.phase !== 'playing') {
            state(job, 'playing', 'En directo');
            wakeAt(job, now + stallMs);
        }
    }

    function check() {
        const job = session;
        if (!job || frozen || job.phase === 'manual') return;
        const now = Date.now();
        if (job.phase === 'offline') {
            if (navigator.onLine) { open(job, true); return; }
            if (now >= job.nextProbe) probe(job);
            else wakeAt(job, job.nextProbe);
            return;
        }
        if (!navigator.onLine && !job.reachable) { offline(job); return; }
        if (job.phase === 'backoff') {
            if (now < job.retryAt) { wakeAt(job, job.retryAt); return; }
            job.tries = Math.min(job.tries + 1, delays.length);
            job.index = (job.index + 1) % job.sources.length;
            open(job, true);
            return;
        }
        const stream = job.stream;
        if (!stream) return;
        sample(job, stream, now);
        const playing = job.phase === 'playing';
        const deadline = stream.lastAdvance + (playing ? stallMs : startupMs);
        if (now >= deadline) {
            // Los segundos de margen ya han transcurrido en un directo bloqueado.
            failure(job, playing ? stream.lastAdvance : now);
        } else {
            wakeAt(job, deadline);
        }
    }

    function open(job, recovering) {
        disconnect(job);
        job.probed = false;
        job.reachable = !navigator.onLine;
        const source = job.sources[job.index];
        if (!source) { manual(job, 'Este navegador no puede abrir la señal. Consulta la web oficial.'); return; }
        const stream = {events:new AbortController(), position:0, playedMs:0, lastAdvance:Date.now(), hls:null};
        job.stream = stream;
        const current = () => session === job && job.stream === stream;
        const options = {signal:stream.events.signal};
        state(job, recovering ? 'reopening' : 'opening', recovering ? 'Reconectando con ' + job.station.name + '…' : 'Conectando…');
        wakeAt(job, stream.lastAdvance + startupMs);

        audio.addEventListener('timeupdate', () => {
            if (current() && !frozen) sample(job, stream, Date.now());
        }, options);
        audio.addEventListener('error', () => { if (current() && audio.error) failure(job); }, options);
        audio.addEventListener('ended', () => { if (current() && audio.ended) failure(job); }, options);
        audio.addEventListener('pause', () => {
            if (!current() || frozen || !audio.paused || audio.error || audio.ended || job.phase !== 'playing') return;
            if (!navigator.onLine) { offline(job); return; }
            // Con el búfer vacío, deja que el vigilante distinga una interrupción.
            if (audio.readyState < 2) return;
            // Pausa externa real (auriculares, sistema). Respeta la decisión.
            cancel();
            notify('Detenida · Al reproducir volverás al directo');
        }, options);

        function play() {
            if (!current()) return;
            audio.play().catch(error => {
                if (!current()) return;
                if (error.name === 'NotAllowedError') manual(job, 'Pulsa Reintentar para iniciar el directo.');
                else failure(job);
            });
        }
        try {
            if (source.type === 'hls' && !audio.canPlayType('application/vnd.apple.mpegurl')) {
                const engine = new Hls({enableWorker:true});
                stream.hls = engine;
                engine.on(Hls.Events.MANIFEST_PARSED, play);
                engine.on(Hls.Events.ERROR, (_, data) => { if (current() && data.fatal) failure(job); });
                engine.attachMedia(audio);
                if (current()) engine.loadSource(source.url);
            } else {
                audio.src = source.url;
                play();
            }
        } catch {
            if (current()) failure(job);
        }
    }

    function start(station) {
        cancel();
        const sources = [station, station.alternate].filter((source, i) => {
            if (!source?.url || (i && source.url === station.url)) return false;
            if (location.protocol === 'https:' && !source.url.startsWith('https://')) return false;
            return source.type !== 'hls' || audio.canPlayType('application/vnd.apple.mpegurl') || window.Hls?.isSupported();
        });
        const job = {station, sources, index:0, tries:0, stream:null, phase:null, timer:null};
        session = job;
        if (!sources.length) manual(job, 'La emisora no tiene una señal compatible.');
        else if (!navigator.onLine) offline(job);
        else open(job, false);
    }

    function resume() {
        const interrupted = frozen && session?.phase === 'playing' && audio.paused;
        frozen = false;
        if (session?.phase === 'offline') session.nextProbe = Date.now();
        if (interrupted && (navigator.onLine || session.reachable)) open(session, true);
        else check();
    }

    function networkChanged() {
        if (!session || frozen || session.phase === 'manual') return;
        if (session.phase === 'offline') session.nextProbe = Date.now();
        // Al despertar, el navegador puede entregar «online» tras haber omitido «offline».
        if (navigator.onLine && session?.phase === 'backoff') session.retryAt = Date.now();
        check();
    }
    window.addEventListener('online', networkChanged);
    window.addEventListener('offline', () => {
        if (session && !frozen && session.phase !== 'manual' && session.phase !== 'offline') offline(session);
    });
    window.addEventListener('focus', resume);
    document.addEventListener('freeze', () => {
        frozen = true;
        if (session) { clearTimeout(session.timer); clearProbe(session); }
    });
    window.addEventListener('pageshow', resume);
    document.addEventListener('resume', resume);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) resume(); });
    navigator.connection?.addEventListener?.('change', networkChanged);

    return {start, cancel,
        get active() { return !!session && session.phase !== 'manual'; },
        get phase() { return session?.phase; }
    };
};
