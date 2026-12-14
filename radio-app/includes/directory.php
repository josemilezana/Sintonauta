<?php
declare(strict_types=1);

const RADIO_CATEGORIES = ['Generalistas', 'Música', 'Deporte'];
const RADIO_DIRECTORY_TTL = 86400;

function radio_fold(string $text): string
{
    return strtolower(strtr($text, [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','ç'=>'c',
        'à'=>'a','è'=>'e','ò'=>'o','ï'=>'i','â'=>'a','ê'=>'e','ô'=>'o','·'=>' ',
        'Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'n','Ç'=>'c',
        'À'=>'a','È'=>'e','Ò'=>'o','Ï'=>'i','Â'=>'a','Ê'=>'e','Ô'=>'o',
    ]));
}

function radio_text(string $text, int $max): string
{
    $text = trim((string)preg_replace('/[\p{Z}\s\p{Cc}]+/u', ' ', strip_tags($text)));
    preg_match('/^.{0,'.$max.'}/us', $text, $match);
    return $match[0] ?? '';
}

function radio_public_url(string $value, bool $onlyHttps = false): string
{
    $value = trim($value);
    if (strlen($value) > 2048 || str_contains($value, '\\') || !filter_var($value, FILTER_VALIDATE_URL)) return '';
    $p = parse_url($value);
    if (!$p || isset($p['user']) || isset($p['pass']) || !in_array($p['scheme'] ?? '', $onlyHttps ? ['https'] : ['http','https'], true)) return '';
    $host = strtolower(trim($p['host'] ?? '', '[].'));
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? $value : '';
    }
    if (!str_contains($host, '.') || str_ends_with($host, '.local') || str_ends_with($host, '.localhost') || preg_match('/^[\d.]+$/D', $host)) return '';
    return $value;
}

function radio_stream(array $raw): string
{
    // Prefer a stable publisher URL. A playlist wrapper needs the resolved stream.
    $urls = array_map('radio_public_url', [(string)($raw['url'] ?? ''), (string)($raw['url_resolved'] ?? '')]);
    foreach ($urls as $url) {
        if ($url === '' || preg_match('/\.(m3u|pls|asx|xspf)$/i', (string)parse_url($url, PHP_URL_PATH))) continue;
        if (str_starts_with($url, 'https://')) return $url;
    }
    return '';
}

function radio_normalize_catalog(array $rows): array
{
    $stations = [];
    foreach ($rows as $raw) {
        if (!is_array($raw) || ($raw['countrycode'] ?? '') !== 'ES' || (int)($raw['lastcheckok'] ?? 0) !== 1) continue;
        $uuid = strtolower((string)($raw['stationuuid'] ?? ''));
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid)) continue;
        $name = radio_text((string)($raw['name'] ?? ''), 130);
        $url = radio_stream($raw);
        if ($name === '' || $url === '') continue;
        $tags = array_filter(array_map('trim', explode(',', radio_text((string)($raw['tags'] ?? ''), 300))), 'strlen');
        $codec = strtoupper(radio_text((string)($raw['codec'] ?? ''), 18));
        if ($codec === 'UNKNOWN') $codec = '';
        if ($codec === 'FLV') continue;
        $hls = !empty($raw['hls']) || preg_match('/\.m3u8$/i', (string)parse_url($url, PHP_URL_PATH));
        $id = 'rb-'.$uuid;
        $stations[$id] = [
            'id'=>$id, 'name'=>$name, 'region'=>radio_text((string)($raw['state'] ?? ''), 90) ?: 'España',
            'tag'=>implode(' · ', array_slice($tags, 0, 3)), 'aliases'=>implode(' ', $tags),
            'url'=>$url, 'web'=>radio_public_url((string)($raw['homepage'] ?? '')),
            'logo'=>radio_public_url((string)($raw['favicon'] ?? ''), true), 'type'=>$hls ? 'hls' : 'audio',
            'codec'=>$codec ?: ($hls ? 'HLS' : ''), 'kbps'=>max(0, (int)($raw['bitrate'] ?? 0)),
        ];
    }
    return $stations;
}

function radio_fetch_catalog(): array
{
    if (!function_exists('curl_init')) return [];
    $path = '/json/stations/search?countrycode=ES&hidebroken=true&order=clickcount&reverse=true&limit=12000';
    foreach (['all.api.radio-browser.info', 'de2.api.radio-browser.info', 'de1.api.radio-browser.info'] as $mirror) {
        if(function_exists('sn_domain')&&(sn_domain('https://'.$mirror)||sn_is('proveedor','radio-browser')))continue;
        $ch = curl_init('https://'.$mirror.$path);
        $body = '';
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT=>4,
            CURLOPT_TIMEOUT=>14, CURLOPT_ENCODING=>'', CURLOPT_USERAGENT=>'Sintonauta/1.0.4 (Spanish radio directory)',
            CURLOPT_WRITEFUNCTION=>static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 12000000) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!$ok || $status !== 200) continue;
        $rows = json_decode($body, true);
        if (is_array($rows) && array_is_list($rows)) {
            $stations = radio_normalize_catalog($rows);
            if ($stations) return $stations;
        }
    }
    return [];
}

function radio_snapshot(string $file): ?array
{
    if (!is_file($file)) return null;
    $snapshot = json_decode((string)@file_get_contents($file), true);
    return !empty($snapshot['updated']) && !empty($snapshot['stations']) && is_array($snapshot['stations']) ? $snapshot : null;
}

function radio_write_file(string $file, string $contents): bool
{
    $tmp = @tempnam(dirname($file), '.radio-');
    if (!$tmp) return false;
    try {
        return realpath(dirname($tmp)) === realpath(dirname($file))
            && @file_put_contents($tmp, $contents) === strlen($contents) && @rename($tmp, $file);
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}

function radio_catalog(bool $refresh): array
{
    $dir = sys_get_temp_dir().'/radioapp-es-'.substr(hash('sha256', __DIR__), 0, 20);
    $cache = $dir.'/catalog.json';
    $snapshot = radio_snapshot($cache) ?? radio_snapshot(__DIR__.'/directorio-es.json');
    $recent = time() - ($snapshot['updated'] ?? 0) < RADIO_DIRECTORY_TTL;
    if (($refresh || !$snapshot) && !$recent && (is_dir($dir) || @mkdir($dir, 0700) || is_dir($dir))) {
        $lock = @fopen($dir.'/refresh.lock', 'c+');
        if ($lock) {
            try {
                if (flock($lock, LOCK_EX | LOCK_NB)) {
                    // Throttle failed lookups too. Other requests can immediately use the previous catalog.
                    $lastTry = (int)stream_get_contents($lock);
                    if (time() - $lastTry > 300) {
                        rewind($lock);
                        ftruncate($lock, 0);
                        fwrite($lock, (string)time());
                        fflush($lock);
                        $stations = radio_fetch_catalog();
                        if ($stations) {
                            $fresh = ['updated'=>time(), 'stations'=>$stations];
                            if (radio_write_file($cache, json_encode($fresh, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) $snapshot = $fresh;
                        }
                    }
                }
            } finally { fclose($lock); }
        }
    }
    if (!$snapshot) throw new RuntimeException('No se puede leer el directorio de emisoras. Vuelve a intentarlo.');
    return $snapshot;
}

function radio_quality(array $s): string
{
    $bitrate = $s['kbps'] ? ((!empty($s['bitrate_approx']) ? '≈' : '').$s['kbps'].' kbps') : '';
    return implode(' · ', array_filter([$bitrate, $s['codec']])) ?: 'Calidad sin indicar';
}

function radio_match_keys(array $station): array
{
    $norm = static fn(string $s): string => trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', radio_fold($s)));
    $region = $norm($station['region']);
    if (in_array($region, ['espana','nacional'], true)) $region = '';
    return [$station['id'], 'url|'.$station['url'], 'name|'.$norm($station['name']).'|'.$region];
}

function radio_known_stations(array $stations): array
{
    $known = [];
    foreach ($stations as $station) {
        foreach (radio_match_keys($station) as $key) $known[$key] ??= $station['id'];
    }
    return $known;
}

function radio_existing_id(array $s, array $known): ?string
{
    foreach (radio_match_keys($s) as $key) if (isset($known[$key])) return $known[$key];
    return null;
}

function radio_site_icon(string $homepage): string
{
    $url = radio_public_url($homepage, true);
    if ($url === '') return '';
    $parts = parse_url($url);
    $host = $parts['host'];
    // The icon of a social profile belongs to the platform.
    if (preg_match('/(?:^|\.)(?:facebook\.com|instagram\.com|youtube\.com|twitter\.com|x\.com|tunein\.com)$/iD', $host)) return '';
    return 'https://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').'/favicon.ico';
}

function radio_search(array $catalog, string $query, int $offset, array $known, array $builtins = [], bool $all = false): array
{
    $needle = radio_fold(trim($query));
    $words = preg_split('/\s+/u', $needle, -1, PREG_SPLIT_NO_EMPTY);
    // Keep the local logo and URL for an original station with the very same stream.
    $originals = array_column($builtins, null, 'url');
    $other = [];
    foreach ($catalog['stations'] as $s) {
        if (!radio_public_url($s['url'], true)) continue;
        if (isset($originals[$s['url']])) {
            $originals[$s['url']]['aliases'] .= ' '.$s['name'].' '.$s['aliases'].' '.$s['region'];
        } else {
            $other[] = $s;
        }
    }
    $matches = [];
    foreach (array_merge(array_values($originals), $other) as $s) {
        if(function_exists('sn_station')&&(sn_station($s)['policy']??'')==='blocked')continue;
        $name = radio_fold($s['name']);
        $haystack = $name.' '.radio_fold($s['region'].' '.$s['tag'].' '.$s['aliases']);
        foreach ($words as $word) if (!str_contains($haystack, $word)) continue 2;
        $rank = $name === $needle ? 0 : (str_starts_with($name, $needle) ? 1 : (str_contains($name, $needle) ? 2 : 3));
        $matches[] = [$rank, $s];
    }
    if ($needle !== '') usort($matches, static fn($a, $b) => $a[0] <=> $b[0]);
    $items = [];
    foreach (array_slice($matches, $offset, $all ? null : 15) as [, $s]) {
        $items[] = ['id'=>$s['id'], 'name'=>$s['name'], 'region'=>$s['region'], 'tag'=>$s['tag'],
            'logo'=>sn_station($s)['logo'], 'siteIcon'=>'', 'aliases'=>$s['aliases'], 'quality'=>radio_quality($s),
            'httpOnly'=>str_starts_with($s['url'], 'http://'),
            'savedId'=>isset($originals[$s['url']]) ? ($known[$s['id']] ?? null) : radio_existing_id($s, $known)];
    }
    return ['items'=>$items, 'total'=>count($matches), 'dated'=>time() - $catalog['updated'] >= RADIO_DIRECTORY_TTL,
        'date'=>gmdate('d/m/Y', $catalog['updated'])];
}

function radio_custom_station(array $s, string $category): array
{
    $initials = [];
    foreach (preg_split('/[\s\-]+/u', trim($s['name']), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        if (preg_match('/[\pL\pN]/u', $word, $m)) $initials[] = $m[0];
        if (count($initials) >= 3) break;
    }
    $s['short'] = strtoupper(implode('', $initials)) ?: 'FM';
    $s['color'] = '#376054';
    $s['category'] = $category;
    $s['bitrate_approx'] = false;
    $s['bitrate_note'] = 'Calidad indicada en Radio Browser para esta señal.';
    return $s;
}
