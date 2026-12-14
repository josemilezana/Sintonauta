'use strict';
const root=new URL('./',self.location.href);
const prefix='radioapp-offline-'+root.pathname+'-', cacheName=prefix+'1.0.4';
const shell=['descargas.html','assets/app.css?v=1.0.4','assets/politica.js?v=1.0.4','assets/podcast-source.js?v=1.0.4','assets/downloads.js?v=1.0.4'].map(x=>new URL(x,root).href);
self.addEventListener('install',event=>event.waitUntil(caches.open(cacheName).then(cache=>cache.addAll(shell)).then(()=>self.skipWaiting())));
self.addEventListener('activate',event=>event.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith(prefix)&&k!==cacheName).map(k=>caches.delete(k)))).then(()=>self.clients.claim())));
self.addEventListener('fetch',event=>{
    const req=event.request,url=new URL(req.url);
    if(req.method!=='GET' || url.origin!==root.origin)return;
    if(shell.includes(url.href)){
        event.respondWith(caches.open(cacheName).then(async cache=>(await cache.match(req)) || fetch(req)));
    } else if(req.mode==='navigate' && !url.search && (url.pathname===root.pathname || url.pathname===root.pathname+'index.php')){
        event.respondWith(fetch(req).catch(()=>caches.open(cacheName).then(cache=>cache.match(shell[0]))));
    }
});
