<?php
declare(strict_types=1);
require_once __DIR__.'/podcast-cache.php';
// El cliente solo elige un número de página o slug; nunca una URL.
function mrr_fetch(string $url): string {
 if(function_exists('sn_domain')&&sn_domain($url))sn_fail('Proveedor suspendido.',403);
 $ch=curl_init($url);$body='';
 curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>22,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'Sintonauta/1.0.4 personal reader',CURLOPT_WRITEFUNCTION=>static function($c,$part)use(&$body){if(strlen($body)+strlen($part)>8000000)return 0;$body.=$part;return strlen($part);}]);
 $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 if(!$ok||$status!==200)throw new RuntimeException('La fuente no responde. Reintenta.');return $body;
}
function mrr_cache(string $key, callable $read, int $ttl=900): array {
 $dir=sys_get_temp_dir().'/radioapp-mrr-v094-'.substr(hash('sha256',__DIR__),0,20);
 if(!is_dir($dir)) @mkdir($dir,0700);
 return podcast_cached_source($dir.'/'.$key.'.json',$read,$ttl);
}
function mrr_page(array $show,int $page,int $ttl=900):array {
 if(function_exists('sn_show_guard'))sn_show_guard($show);
 return mrr_cache('page-'.$page,static function()use($show,$page){
  $xml=mrr_fetch($show['feed'].($page>1?'?paged='.$page:''));$data=podcast_parse($xml,$show);
  $data['page']=$page;$data['has_more']=count($data['episodes'])>=10;return $data;
 },$ttl);
}
