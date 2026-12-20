<?php
declare(strict_types=1);
require_once __DIR__.'/mrr.php';
require_once __DIR__.'/directory.php';
require_once __DIR__.'/podcast-index.php';
require_once __DIR__.'/podcast-snapshot.php';
function podcast_builtins(): array {
 static $builtins;
 return $builtins ??= json_decode(file_get_contents(__DIR__.'/podcast-fijos.json'),true,512,JSON_THROW_ON_ERROR);
}
function podcast_catalog(): array {
 static $catalog;
 if ($catalog !== null) return $catalog;
 $path=getenv('RADIOAPP_LEGACY_PODCASTS') ?: __DIR__.'/podcast-directory.json';
 $index=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
 if (!is_array($index)) throw new RuntimeException('Directorio heredado de podcasts no válido.');
 return $catalog=podcast_builtins()+$index;
}
function podcast_user_catalog(array $user): array
{
    return podcast_catalog() + ($user['podcast_index'] ?? []);
}

function podcast_is_ivoox(array $show): bool
{
    if (!empty($show['opmlImported'])) return rp_ivoox_show($show);
    if (($show['provider'] ?? '') === 'ivoox') return true;
    return ($show['provider'] ?? '') === 'podcastindex'
        && (bool)preg_match('/(?:^|\.)ivoox\.com$/iD', parse_url($show['feed'], PHP_URL_HOST) ?? '');
}

function podcast_url(string $value): string {
 $p=parse_url(trim($value));
 return radio_public_url(trim($value),true);
}
// Conservar el enlace del RSS, incluidos los redireccionamientos del editor.
function podcast_audio_url(string $value, array $show): string {
 return ($show['provider']??'')==='podcastindex' ? radio_public_url($value, true) : podcast_url($value);
}
// Recover only a candidate, never proxy or probe media on the hosting server.
// TLS and actual playback are checked by the existing client. Keep publisher
// tracking prefixes and the original enclosure for rights checks and identity.
function podcast_audio_https_candidate(string $value, array $show): array {
 if (($show['provider']??'')!=='podcastindex' || podcast_is_ivoox($show)) return [];
 $value=trim($value);
 if (!str_starts_with($value,'http://') || podcast_index_feed_url($value)==='') return [];
 $p=parse_url($value);
 $host=strtolower($p['host']??'');
 if (isset($p['port']) || isset($p['fragment']) || rp_ivoox_host($value)
     || preg_match('/\.(?:local|localhost|internal|home|lan|test|invalid)$/iD',$host)) return [];
 $candidate='https://'.substr($value,7);
 $target='';
 // Podtrac documents dts.podtrac.com/redirect.mp3/ as its current HTTPS
 // measurement prefix. Only translate its exact old MP3 prefix; do not strip
 // tracking, advertising or access parameters from any enclosure.
 if (preg_match('~^http://(?:www\.)?podtrac\.com/pts/redirect\.mp3/(.+)$~D',$value,$m)) {
  $target='https://'.$m[1];
  $parts=parse_url($target);
  if (!$parts || podcast_index_feed_url($target)==='' || isset($parts['port'])
      || isset($parts['fragment']) || empty($parts['path']) || rp_ivoox_host($target)
      || preg_match('/\.(?:local|localhost|internal|home|lan|test|invalid)$/iD',$parts['host']??'')) return [];
  $candidate='https://dts.podtrac.com/redirect.mp3/'.$m[1];
 }
 if (radio_public_url($candidate,true)==='') return [];
 return ['url'=>$candidate,'sourceAudioUrl'=>$value,'sourceAudioTarget'=>$target];
}
function podcast_select_audio(array $enclosures,array $show,bool $restricted): array {
 // Preserve the original selection and episode hashes, including old episodes
 // without GUID whose only enclosure was HTTP (old URL was empty).
 $legacy='';
 foreach($enclosures as $raw){$legacy=podcast_audio_url($raw,$show);if($legacy!=='')break;}
 $result=['url'=>$restricted?'':$legacy,'legacyUrl'=>$legacy];
 if($restricted || $legacy!=='')return $result;
 foreach($enclosures as $raw){
  $candidate=podcast_audio_https_candidate($raw,$show);
  if($candidate)return $candidate+['legacyUrl'=>$legacy];
 }
 return $result;
}
function podcast_text(string $value): string { return trim(html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8')); }
function podcast_description_text(string $value): string
{
    $text = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $text) ?? '';
    $text = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6])\s*>~i', "\n", $text) ?? '';
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[\p{Zs}\t]+/u', ' ', str_replace(["\r\n","\r"], "\n", $text)) ?? '';
    $text = preg_replace('/ *\n */u', "\n", $text) ?? '';
    return trim(preg_replace('/\n{3,}/u', "\n\n", $text) ?? '');
}

function podcast_fans_only(string $title, string $notes, bool $ivoox): bool
{
    $exclusive = '/(?:episodio exclusivo|exclusivo para (?:los )?(?:fans|mecenas)|exclusive content|contenido exclusivo)/iu';
    if (!$ivoox) return (bool) preg_match($exclusive, $title.' '.$notes);
    if (preg_match($exclusive, $title)) return true;
    // A reference to another exclusive episode in the notes is not an access label.
    return (bool) preg_match('/^\s*(?:episodio exclusivo\b|contenido exclusivo\b|exclusive content\b|(?:este (?:episodio|audio) es )?exclusivo para (?:los )?(?:mecenas|fans)\b|agradece a este podcast.{0,130}episodios exclusivos como [ée]ste)/isu', $notes);
}

function podcast_ivoox_preview_file(string $url): bool
{
    $parts = parse_url($url);
    return $parts && ($parts['scheme'] ?? '') === 'https'
        && preg_match('/(?:^|\.)ivoox\.com$/iD', $parts['host'] ?? '')
        && (bool) preg_match('/^preview[-_].+\.mp3$/iD', basename(rawurldecode($parts['path'] ?? '')));
}

function podcast_ivoox_feed_audio(string $url): bool
{
    // Only these publisher-owned enclosure URLs can receive a HEAD request.
    return (bool) preg_match('~^https://(?:www\.)?ivoox\.com/[a-z0-9%._\-]*_mf_\d+_feed_\d+\.mp3(?:\?[^\s#]*)?$~iD', $url);
}

function podcast_ivoox_labels(array $data, array $show): array
{
    if (($show['provider'] ?? '') !== 'podcastindex') $data['show'] = $show;
    // RSS cache metadata originates with the editor; keep the user's label.
    if (!empty($show['opmlImported'])) {
        $data['show']['name']=$show['name'];
        $show=$data['show'];
    }
    if (!podcast_is_ivoox($show)) return $data;
    foreach ($data['episodes'] as &$episode) {
        if ($episode['restricted']) continue;
        $url = $episode['url'] ?? '';
        $episode['originals'] = (bool) preg_match('/escucha\s+el\s+episodio\s+completo\s+en\s+(?:la\s+(?:app|aplicaci[oó]n)\s+de\s+)?ivoox\b.{0,120}\bivoox\s+originals\b/isu', $episode['description']);
        $episode['preview'] = podcast_ivoox_preview_file($url);
        $episode['checkPreview'] = !$episode['preview'] && podcast_ivoox_feed_audio($url);
    }
    unset($episode);
    return $data;
}

function podcast_cache_dir(): string
{
    return sys_get_temp_dir().'/radioapp-podcasts-'.substr(hash('sha256', __DIR__), 0, 20);
}

function podcast_cache_file(array $show): string
{
    // Do not mix independently imported RSS metadata with Podcast Index caches.
    $key=$show['id'];
    if (!empty($show['opmlImported'])) $key.='-rss-'.hash('sha256',$show['feed']);
    return podcast_cache_dir().'/'.$key.'.json';
}

function podcast_check_preview(array $show, string $episodeId): ?bool
{
    rp_check_ivoox($show);
    if (!podcast_is_ivoox($show) || !preg_match('/^[0-9a-f]{64}$/D', $episodeId)) return null;
    $dir = podcast_cache_dir();
    $feed = json_decode((string) @file_get_contents(podcast_cache_file($show)), true);
    $url = '';
    foreach ($feed['episodes'] ?? [] as $episode) {
        if ($episode['id'] === $episodeId && !$episode['restricted']) {
            $url = $episode['url'];
            break;
        }
    }
    if (!podcast_ivoox_feed_audio($url)) return null;
    $file = $dir.'/preview-'.$episodeId.'.json';
    $saved = json_decode((string) @file_get_contents($file), true);
    $key = hash('sha256', $url);
    if (($saved['key'] ?? '') === $key && ($saved['expires'] ?? 0) > time()) return $saved['preview'];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 7,
        CURLOPT_USERAGENT => 'Sintonauta/1.0.4 personal RSS reader'
    ]);
    $ok = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $target = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    // Inspect the publisher's redirect without following it or downloading the audio.
    $preview = null;
    if ($ok !== false && $code >= 300 && $code < 400) {
        if (podcast_ivoox_preview_file($target)) $preview = true;
        elseif (preg_match('~^https://audio\.ivoox\.com/[^?#]+\.mp3(?:[?#]|$)~i', $target)) $preview = false;
    }
    radio_write_file($file, json_encode(['key'=>$key, 'expires'=>time()+($preview === null ? 60 : 86400), 'preview'=>$preview], JSON_THROW_ON_ERROR));
    return $preview;
}

function podcast_episode_images(SimpleXMLElement $item, SimpleXMLElement $itunes): array
{
    $candidates = [(string)($itunes->image?->attributes()?->href ?? '')];
    $candidates[]=(string)($item->children('https://www.itunes.com/dtds/podcast-1.0.dtd')->image?->attributes()?->href??'');
    $mediaNs = 'http://search.yahoo.com/mrss/';
    $media = $item->children($mediaNs);
    $groups = [$media];
    foreach ($media->group as $group) $groups[] = $group->children($mediaNs);
    foreach ($groups as $group) {
        foreach ($group->thumbnail as $thumb) $candidates[] = (string)$thumb->attributes()->url;
        foreach ($group->content as $content) {
            $attrs = $content->attributes();
            if ((string)$attrs->medium === 'image' || str_starts_with((string)$attrs->type, 'image/')) {
                $candidates[] = (string)$attrs->url;
            }
            foreach ($content->children($mediaNs)->thumbnail as $thumb) $candidates[] = (string)$thumb->attributes()->url;
        }
    }
    $candidates[] = (string)($item->image->url ?? '');
    $candidates[] = (string)($item->image['href'] ?? '');
    $candidates[] = (string)($item->image['url'] ?? '');
    $candidates[] = (string)$item->image;
    foreach ($item->enclosure as $enclosure) {
        if (str_starts_with((string)$enclosure['type'], 'image/')) $candidates[] = (string)$enclosure['url'];
    }
    $images = $item->children('https://podcastindex.org/namespace/1.0')->images;
    foreach (explode(',', (string)($images?->attributes()?->srcset ?? '')) as $entry) {
        $candidates[] = preg_split('/\s+/', trim($entry), 2)[0];
    }
    $urls=[];
    foreach ($candidates as $candidate) {
        $url = podcast_cover_https($candidate);
        if ($url !== '') $urls[$url]=true;
        if(count($urls)>=4)break;
    }
    return array_keys($urls);
}

function podcast_parse(string $xml, array $show): array {
 if(strlen($xml)>8000000 || preg_match('/<!DOCTYPE|<!ENTITY/i',$xml)) throw new RuntimeException('Feed no válido.');
 $previous=libxml_use_internal_errors(true);
 try { $root=simplexml_load_string($xml,SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOCDATA); }
 finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
 if(!$root || !isset($root->channel)) throw new RuntimeException('No se pudo leer el feed.');
 if (($show['provider'] ?? '') === 'podcastindex') {
  $channel = $root->channel;
  if (!empty($show['opmlImported'])) {
   // Do not share a user-supplied OPML title in the per-feed cache.
   $show['name']=radio_text(podcast_text((string)$channel->title),200) ?: (string)parse_url($show['feed'],PHP_URL_HOST);
  }
  $itunes = $channel->children('http://www.itunes.com/dtds/podcast-1.0.dtd');
  $description = podcast_description_text((string)$channel->description) ?: podcast_description_text((string)$itunes->summary);
  $show['description'] = radio_text($description, 350) ?: $show['description'];
  $show['web'] = radio_public_url((string)$channel->link) ?: $show['web'];
 }
 $channel=$root->channel;
 $urls=podcast_episode_images($channel,$channel->children('http://www.itunes.com/dtds/podcast-1.0.dtd'));
 // Keep bundled art first for personal presets. For catalog shows prefer the current feed.
 $previous=$show['logo']??'';
 if($previous && $previous!=='assets/icon-192.png'){
  if(($show['provider']??'')==='podcastindex')$urls[]=$previous;
  else array_unshift($urls,$previous);
 }
 $urls=array_values(array_unique($urls));
 $show['logo']=array_shift($urls)?:'assets/icon-192.png';
 $show['coverAlternates']=$urls;
 $ivoox = podcast_is_ivoox($show);
 $episodes=[];
 foreach($root->channel->item as $item){
  $title=podcast_text((string)$item->title);
  $it=$item->children('http://www.itunes.com/dtds/podcast-1.0.dtd');
  $content=(string)$item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
  $description=podcast_description_text((string)$item->description);
  if($description==='')$description=podcast_description_text((string)$it->summary) ?: podcast_description_text($content);
  $restricted=podcast_fans_only($title,$description,$ivoox);
  $enclosures=[];
  foreach($item->enclosure as $enclosure){
   if(str_starts_with(strtolower((string)$enclosure['type']),'image/'))continue;
   $enclosures[]=(string)$enclosure['url'];
  }
  $audio=podcast_select_audio($enclosures,$show,$restricted);
  $url=$audio['url'];
  $link=radio_public_url((string)$item->link, true) ?: $show['web'];
  $published=trim((string)$item->pubDate);
  if($published==='')$published=trim((string)$item->children('http://purl.org/dc/elements/1.1/')->date);
  $date=$published!==''?strtotime($published):false;
  $images=podcast_episode_images($item,$it);
  $primary=array_shift($images)??'';
  $episodes[]=['id'=>hash('sha256',$show['id'].'|'.((string)$item->guid ?: $audio['legacyUrl'].$title)), 'title'=>$title,'description'=>$description,'image'=>$primary,'imageAlternates'=>$images,'publicArt'=>$primary!=='','url'=>$restricted?'':$url,'web'=>$link,'restricted'=>$restricted,'date'=>$date!==false?gmdate('Y-m-d',$date):'','publishedAt'=>$date!==false?$date:null,'duration'=>podcast_text((string)$it->duration)];
  if(isset($audio['sourceAudioUrl'])) {
   $episodes[count($episodes)-1]['sourceAudioUrl']=$audio['sourceAudioUrl'];
   $episodes[count($episodes)-1]['sourceAudioTarget']=$audio['sourceAudioTarget'];
  }
  if(count($episodes)>=1000)break;
 }
 return ['show'=>$show,'episodes'=>$episodes,'stale'=>false,'format'=>5];
}
function podcast_load(array $show, int $ttl=900): array {
 rp_check_ivoox($show);
 if(!function_exists('curl_init') || !function_exists('simplexml_load_string')) throw new RuntimeException('Activa las extensiones PHP cURL y SimpleXML.');
 $dir=podcast_cache_dir();
 if(!is_dir($dir)) @mkdir($dir,0700);
 $result=podcast_cached_source(podcast_cache_file($show),static function() use ($show): array {
  if (($show['provider'] ?? '') === 'podcastindex') {
   $body = podcast_index_feed_body($show['feed'],$viaIvoox,$resolved);
   if ($viaIvoox) $show['meta']['host']='iVoox';
  } else {
   $ch=curl_init($show['feed']);$body='';
   curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'Sintonauta/1.0.4 personal RSS reader',CURLOPT_WRITEFUNCTION=>static function($c,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>8000000)return 0;$body.=$chunk;return strlen($chunk);}]);
   $ok=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
   if($ok===false || $code!==200)throw new RuntimeException('La fuente no está disponible. Prueba de nuevo o abre su web.');
  }
  $parsed=podcast_parse($body,$show);
  if(isset($resolved)&&!empty($parsed['episodes'])&&empty($show['opmlImported']))sn_pi_observe($show['feed'],$resolved);
  return $parsed;
 },$ttl,5);
 // Una copia en caché también debe respetar el permiso actual.
 rp_check_ivoox($result['show']??$show);
 return function_exists('sn_filter')?sn_filter($result,$result['show']??$show):$result;
}
