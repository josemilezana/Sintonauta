(() => {
'use strict';
// Misma clasificación en la portada, el reproductor y la vista sin conexión.
const domains=/(?:^|\.)(?:ivoox\.(?:com|es|net|fm)|ivooxcdn\.com)$/i;
function host(url) {
    if (!url) return false;
    try {return domains.test(new URL(url,location.href).hostname.replace(/\.+$/,''));}
    catch {return false;}
}
function source(show) {
    const platform=String(show?.meta?.host || '').trim().replace(/\.+$/,'');
    return /^ivoox$/i.test(show?.provider || '') || /^ivoox[-:]/i.test(show?.id || '')
        || /^ivoox$/i.test(platform) || domains.test(platform) || host(show?.feed);
}
function related(show,ep=null) {
    return source(show) || source(ep?.show) || host(ep?.url);
}
// Autorizar una conexión no habilita el almacenamiento de audio.
function canDownload(show,ep) {
    return window.SN?.download(show,ep) && !!ep?.url && !ep.restricted && !related(show,ep);
}
window.RPSource=Object.freeze({host,related,canDownload});
})();
