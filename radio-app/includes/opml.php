<?php
declare(strict_types=1);
require_once __DIR__.'/podcasts.php';

const SN_OPML_MAX_BYTES = 1048576;
const SN_OPML_MAX_FEEDS = 1000;
const SN_OPML_MAX_OUTLINES = 5000;

// Only public, ordinary HTTP(S) feed URLs. Actual feed requests go through the
// existing public DNS pinning and per-redirect validation, never through a proxy.
// Preserve the full query string (some publishers use it to identify the feed).
function sn_opml_url(string $raw): string {
    $raw=trim($raw);
    if ($raw==='' || preg_match('/[\x00-\x20\x7f]/', $raw)) return '';
    $parts=parse_url($raw);
    if (!$parts || isset($parts['fragment'])) return '';
    $url=podcast_index_feed_url($raw);
    if ($url==='') return '';
    $host=(string)parse_url($url, PHP_URL_HOST);
    if (preg_match('/\.(?:local|localhost|internal|home|lan|test|invalid)$/iD',$host)) return '';
    return $url;
}

function sn_opml_parse(mixed $raw): array {
    if (!is_string($raw) || $raw==='' || strlen($raw)>SN_OPML_MAX_BYTES)
        throw new RadioAccountError('El archivo OPML debe ocupar como máximo 1 MiB y no estar vacío.',400);
    if (!preg_match('//u',$raw) || str_contains($raw,"\0"))
        throw new RadioAccountError('El archivo debe ser XML en UTF-8.',400);
    if (preg_match('/^\s*(?:\xEF\xBB\xBF)?<\?xml\s+[^?]*encoding\s*=\s*["\']([^"\']+)["\']/i',$raw,$encoding)
        && !in_array(strtolower($encoding[1]),['utf-8','utf8','us-ascii'],true))
        throw new RadioAccountError('El archivo debe estar en UTF-8.',400);
    if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i',$raw))
        throw new RadioAccountError('Por seguridad no se admiten declaraciones DTD ni entidades XML.',400);
    if (!class_exists('DOMDocument')) throw new RadioAccountError('Activa la extensión DOM de PHP.',503);
    $prev=libxml_use_internal_errors(true);
    try {
        $doc=new DOMDocument();
        $ok=$doc->loadXML($raw,LIBXML_NONET);
        if (!$ok || $doc->doctype || strtolower($doc->documentElement?->localName ?? '')!=='opml')
            throw new RadioAccountError('El archivo no es un OPML válido.',400);
        if (!in_array(strtolower($doc->encoding ?: 'utf-8'),['utf-8','utf8','us-ascii'],true))
            throw new RadioAccountError('El archivo debe estar en UTF-8.',400);
        $xpath=new DOMXPath($doc);
        $bodies=$xpath->query('/*[local-name()="opml"]/*[local-name()="body"]');
        if (!$bodies || $bodies->length!==1) throw new RadioAccountError('El OPML debe contener una sección body.',400);
        $outlines=$xpath->query('.//*[local-name()="outline"]',$bodies->item(0));
        if (!$outlines || $outlines->length>SN_OPML_MAX_OUTLINES)
            throw new RadioAccountError('El OPML contiene demasiadas entradas.',400);
        $feeds=[]; $invalid=0; $count=0;
        foreach ($outlines as $outline) {
            // Folder outlines do not represent subscriptions.
            $hasFeed=$outline->hasAttribute('xmlUrl');
            if (!$hasFeed && strcasecmp(trim($outline->getAttribute('type')),'rss')!==0) continue;
            if (++$count>SN_OPML_MAX_FEEDS) throw new RadioAccountError('Se admiten hasta 1000 feeds por archivo OPML.',400);
            $url=sn_opml_url($outline->getAttribute('xmlUrl'));
            if ($url==='') {$invalid++;continue;}
            $title=radio_text($outline->getAttribute('title'),200) ?: radio_text($outline->getAttribute('text'),200);
            $feeds[]=['feed'=>$url,'name'=>$title ?: (string)parse_url($url,PHP_URL_HOST)];
        }
        return ['feeds'=>$feeds,'total'=>$count,'invalid'=>$invalid];
    } finally {libxml_clear_errors();libxml_use_internal_errors($prev);}
}

function sn_opml_feed_key(string $url): string {
    // Same identity as directory subscriptions; never match by title, publisher
    // or an imprecise search result. Separate alternative feeds stay separate.
    return podcast_index_feed_key($url);
}

function sn_opml_plan(array $user,array $parsed,array $catalog): array {
    $ids=$user['podcasts'] ?? RADIO_DEFAULT_PODCASTS;
    $subscribed=array_fill_keys($ids,true);
    $known=[]; $existing=[];
    foreach ($catalog as $id=>$show) {
        $feed=sn_opml_url((string)($show['feed']??''));
        if ($feed==='') continue;
        $key=sn_opml_feed_key($feed);
        $known[$key]??=$show;
        if (isset($subscribed[$id])) $existing[$key]=true;
    }
    $add=[]; $seen=[]; $duplicates=0; $blocked=0;
    foreach ($parsed['feeds'] as $entry) {
        $url=$entry['feed']; $key=sn_opml_feed_key($url);
        $id='pi-'.hash('sha256',$key);
        $show=$known[$key]??[
            'id'=>$id,'provider'=>'podcastindex','opmlImported'=>true,'name'=>$entry['name'],'short'=>'RSS','color'=>'#36594b',
            'description'=>'RSS importado','logo'=>'assets/icon-192.png','web'=>$url,'feed'=>$url
        ];
        // Check the original submitted URL as well as the matched canonical
        // subscription. Never let a different title bypass a feed/domain ban.
        try {
            sn_show_guard($show);
            sn_show_guard(array_replace($show,['feed'=>$url]));
        } catch (RadioAccountError $err) {
            if ($err->getCode()!==403) throw $err;
            $blocked++;continue;
        }
        $id=$show['id'];
        if (isset($seen[$key]) || isset($existing[$key]) || isset($subscribed[$id]) || isset($add[$id])) {
            $duplicates++;continue;
        }
        $seen[$key]=true;
        $add[$id]=$show;
    }
    return ['add'=>$add,'total'=>$parsed['total'],'invalid'=>$parsed['invalid'],'duplicates'=>$duplicates,'blocked'=>$blocked];
}

function sn_opml_summary(array $plan): array {
    return ['total'=>$plan['total'],'invalid'=>$plan['invalid'],'duplicates'=>$plan['duplicates'],
        'blocked'=>$plan['blocked'],'new'=>count($plan['add']),
        'sample'=>array_slice(array_column(array_values($plan['add']),'name'),0,20)];
}

function sn_opml_apply(array &$user,array $plan): array {
    $ids=$user['podcasts']??RADIO_DEFAULT_PODCASTS;
    foreach ($plan['add'] as $id=>$show) {
        $ids[]=$id;
        // Imported feeds use the existing safe Podcast Index transport internally,
        // never the unpinned legacy cURL path, even on a code-only rollback.
        if (!isset(podcast_catalog()[$id])) $user['podcast_index'][$id]=$show;
        $user['subscription_start'][$id]=['token'=>bin2hex(random_bytes(8)),'at'=>time()];
    }
    if ($plan['add']) $user['podcasts']=$ids;
    return ['ids'=>$ids,'podcasts'=>array_values(array_intersect_key(podcast_user_catalog($user),array_flip($ids)))];
}

// OPML stays within the existing authenticated account dispatcher.
// Explicitly require a registered, active user and valid POST/CSRF even if
// a local installation has customized its authentication controller.
function sn_opml_request(): void {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST')
        throw new RadioAccountError('Método no permitido.',405);
    if (!empty($GLOBALS['guest']))
        throw new RadioAccountError('Esta acción requiere una cuenta registrada.',403);
    radio_csrf();
    radio_actor(radio_accounts());
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
}

function sn_opml_import(array $fields): array {
    $op=$fields['operation']??'';
    if (!in_array($op,['preview','import'],true)) throw new RadioAccountError('Operación OPML desconocida.',400);
    $parsed=sn_opml_parse($fields['opml']??null);
    if ($op==='preview') {
        $user=radio_listener();
        return sn_opml_summary(sn_opml_plan($user,$parsed,podcast_user_catalog($user)));
    }
    // Recalculate with the current account state inside its existing write lock.
    // No HTTP requests, account replacement, or changes to unrelated preferences.
    return radio_edit_listener(static function(array &$user) use ($parsed): array {
        $plan=sn_opml_plan($user,$parsed,podcast_user_catalog($user));
        return sn_opml_summary($plan)+sn_opml_apply($user,$plan);
    });
}

function sn_opml_xml(array $user,array $catalog): string {
    if (!class_exists('DOMDocument')) throw new RadioAccountError('Activa la extensión DOM de PHP.',503);
    $doc=new DOMDocument('1.0','UTF-8');
    $doc->formatOutput=true;
    $opml=$doc->appendChild($doc->createElement('opml'));
    $opml->setAttribute('version','2.0');
    $head=$opml->appendChild($doc->createElement('head'));
    $head->appendChild($doc->createElement('title','Sintonauta - Podcasts'));
    $body=$opml->appendChild($doc->createElement('body'));
    foreach ($user['podcasts']??RADIO_DEFAULT_PODCASTS as $id) {
        $show=$catalog[$id]??null;
        if (!$show) continue;
        try {sn_show_guard($show);} catch (RadioAccountError $err) {
            if ($err->getCode()!==403) throw $err;
            continue;
        }
        $url=sn_opml_url((string)($show['feed']??''));
        if ($url==='') continue;
        $title=radio_text((string)($show['name']??''),200) ?: (string)parse_url($url,PHP_URL_HOST);
        $outline=$body->appendChild($doc->createElement('outline'));
        $outline->setAttribute('type','rss');
        $outline->setAttribute('text',$title);
        $outline->setAttribute('title',$title);
        $outline->setAttribute('xmlUrl',$url);
        // No account details, artwork, episode URLs, progress or credentials.
    }
    $xml=$doc->saveXML();
    if (!is_string($xml)) throw new RadioAccountError('No se pudo generar el OPML.',503);
    return $xml;
}

function sn_opml_download(): never {
    $user=radio_listener();
    $xml=sn_opml_xml($user,podcast_user_catalog($user));
    header('Cache-Control: no-store');
    header('Content-Type: application/xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="Sintonauta-podcasts-'.gmdate('Y-m-d').'.opml"');
    echo $xml;
    exit;
}
