<?php
declare(strict_types=1);
require_once __DIR__.'/privacidad.php';

const PODCAST_INDEX_AGENT = 'Sintonauta/1.0.4 (podcast RSS reader)';

function podcast_index_query(mixed $term): string
{
    $query = is_string($term) ? trim((string)preg_replace('/\s+/u', ' ', $term)) : '';
    if (!preg_match('/^[^\p{C}]{2,80}$/uD', $query)) {
        throw new InvalidArgumentException('Escribe entre 2 y 80 caracteres para buscar en Podcast Index.');
    }
    return $query;
}

function podcast_index_feed_url(string $url): string
{
    $url = radio_public_url($url);
    if ($url === '') return '';
    $parts = parse_url($url);
    $host = strtolower($parts['host']);
    $port = $parts['scheme'] === 'https' ? 443 : 80;
    if (($parts['port'] ?? $port) !== $port || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        || !preg_match('/\.[a-z][a-z0-9-]*$/iD', $host)) return '';
    return $parts['scheme'].'://'.$host.($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
}

function podcast_index_feed_key(string $url): string
{
    $host = parse_url($url, PHP_URL_HOST) ?? '';
    $path = parse_url($url, PHP_URL_PATH) ?? '';
    if (preg_match('/(?:^|\.)ivoox\.com$/iD', $host) && preg_match('/_fg_f(\d+)(?:_filtro_1)?\.xml$/iD', $path, $id)) return 'ivoox:'.$id[1];
    if (preg_match('/(?:^|\.)rtve\.es$/iD', $host) && preg_match('~/programas/(\d+)/audios\.rss$~iD', $path, $id)) return 'rtve:'.$id[1];
    $params = parse_url($url, PHP_URL_QUERY);
    return strtolower($host).rtrim($path, '/').($params === null ? '' : '?'.$params);
}

function podcast_index_results(array $rows): array
{
    static $known;
    if ($known === null) {
        $known = [];
        foreach (podcast_catalog() as $show) $known[podcast_index_feed_key($show['feed'])] ??= $show;
    }
    $results = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row['feedUrl'] ?? null)) continue;
        $url = podcast_index_feed_url($row['feedUrl']);
        $field = static fn(string $key): string => is_string($row[$key] ?? null) ? $row[$key] : '';
        $name = radio_text($field('collectionName') ?: $field('trackName'), 200);
        if ($url === '' || $name === '') continue;
        $key = podcast_index_feed_key($url);
        $id = 'pi-'.hash('sha256', $key);
        $author = radio_text($field('artistName'), 160);
        $genre = radio_text($field('primaryGenreName'), 60);
        $show = $known[$key] ?? [
            'id'=>$id, 'provider'=>'podcastindex', 'name'=>$name, 'short'=>'PI', 'color'=>'#36594b',
            'description'=>radio_text($field('description'), 350) ?: implode(' · ', array_filter([$author, $genre])),
            'logo'=>podcast_cover_https($field('artworkUrl600') ?: $field('artworkUrl100')) ?: 'assets/icon-192.png',
            'web'=>$url, 'feed'=>$url
        ];
        $results[$show['id']] ??= $show;
    }
    return $results;
}

function podcast_index_search(string $query): array
{
    $page=podcast_snapshot_page(['q'=>$query,'scope'=>'podcastindex']);
    $programs=array_column($page['podcasts'] ?? [], null, 'id');
    return ['programs'=>$programs,'stale'=>false];
}

// The RSS host is supplied by a public directory. Pin validated public addresses on every hop.
function podcast_index_addresses(string $host): array
{
    $ips = function_exists('gethostbynamel') ? (@gethostbynamel($host) ?: []) : [];
    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, $ips ? DNS_AAAA : DNS_A | DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (isset($record['ip'])) $ips[] = $record['ip'];
            if (isset($record['ipv6'])) $ips[] = $record['ipv6'];
        }
    }
    $addresses = [];
    foreach (array_unique($ips) as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) continue;
        $bits = inet_pton($ip);
        if (strlen($bits) === 4 && ord($bits[0]) >= 224) continue;
        if (strlen($bits) === 16) {
            if ((ord($bits[0]) & 0xe0) !== 0x20 || substr($bits, 0, 2) === "\x20\x02" || substr($bits, 0, 4) === "\x20\x01\x00\x00") continue;
            $ip = '['.$ip.']';
        }
        $addresses[] = $ip;
    }
    if (!$addresses) throw new RuntimeException('El editor no tiene una dirección pública disponible.');
    return $addresses;
}

function podcast_index_feed_body(string $url, ?bool &$viaIvoox=null, ?string &$resolved=null): string
{
    $viaIvoox=false;
    $deadline = microtime(true) + 15;
    for ($hop = 0; $hop <= 4; $hop++) {
        $url = podcast_index_feed_url($url);
        rp_check_ivoox(['feed'=>$url]);
        if (rp_ivoox_host($url)) $viaIvoox=true;
        if ($url === '') throw new RuntimeException('La dirección del RSS no está disponible.');
        $host = parse_url($url, PHP_URL_HOST);
        $port = str_starts_with($url, 'https://') ? 443 : 80;
        $ips = podcast_index_addresses($host);
        $timeLeft = (int)(($deadline - microtime(true)) * 1000);
        if ($timeLeft <= 0) break;
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE=>[$host.':'.$port.':'.implode(',', $ips)], CURLOPT_PROXY=>'',
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_ENCODING=>'',
            CURLOPT_USERAGENT=>PODCAST_INDEX_AGENT, CURLOPT_CONNECTTIMEOUT_MS=>min(4000,$timeLeft), CURLOPT_TIMEOUT_MS=>$timeLeft,
            CURLOPT_WRITEFUNCTION=>static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 8000000) return 0;
                $body .= $chunk;
                return strlen($chunk);
            }
        ]);
        $ok = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $redirect = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if (!$ok) break;
        if ($status === 200) { $resolved=$url; return $body; }
        if (!in_array($status, [301,302,303,307,308], true) || !$redirect) break;
        $url = $redirect;
    }
    throw new RuntimeException('No se pudo leer el RSS del editor. Prueba de nuevo más tarde.');
}

// Resolve a selected search result on the server before entering the accounts file lock.
function podcast_index_candidate(string $id, mixed $term, mixed $entry = null): array
{
    if ($entry !== null && $entry !== '') return podcast_snapshot_candidate($id, $entry);
    try {
        $query = podcast_index_query($term);
        $programs = podcast_index_search($query)['programs'];
    } catch (InvalidArgumentException $error) {
        throw new RadioAccountError($error->getMessage(), 400);
    } catch (RuntimeException $error) {
        throw new RadioAccountError($error->getMessage(), 502);
    }
    if (!isset($programs[$id])) {
        throw new RadioAccountError('Este programa ya no figura en esa búsqueda. Vuelve a buscarlo.', 409);
    }
    return $programs[$id];
}

function podcast_cover_https(string $url):string {
    $url=trim($url);
    if(str_starts_with($url,'//'))$url='https:'.$url;
    $url=preg_replace('~^http://~i','https://',$url);
    // Encode literal spaces and UTF-8 bytes from old feeds, leaving signed query strings intact.
    $url=preg_replace_callback('/[ \x80-\xff]+/',static fn($m)=>rawurlencode($m[0]),$url);
    return radio_public_url($url,true);
}
