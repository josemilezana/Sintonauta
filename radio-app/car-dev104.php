<?php
// SPDX-License-Identifier: AGPL-3.0-only
declare(strict_types=1);
// Authenticated Android Auto bridge.
// DEV: authenticated car catalogue, bounded cached news and voice search.
// No new database, external search, account fields or media proxy.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$op=$_GET['op']??'';
$method=$_SERVER['REQUEST_METHOD']??'';
if(!is_string($op)||!in_array($op,['stations','shows','episodes','resume','queue','select','sync','news','favorites','habitual','search'],true)
    || array_diff(array_keys($_GET),['op','show','episode','page','offset','list','station','next','step'])
    || (in_array($op,['sync','search'],true)?$method!=='POST':$method!=='GET')
    || array_diff(array_keys($_POST),$op==='search'?['q']:($op==='sync'?['csrf','epoch','cleared','policy','ivoox','batch','point']:[]))) {
    http_response_code(400);echo '{"error":"Solicitud no válida."}';exit;
}
// The common authentication dispatcher must treat this as an API request,
// not a login form POST. The marker is internal (the public query whitelist
// above rejects incoming directory/account/action parameters).
$_GET['directory']='car-dev104';
require __DIR__.'/includes/auth.php';
unset($_GET['directory']);
if(!$access||$guest||$showGate){http_response_code(401);echo '{"error":"Inicia sesión en Sintonauta desde el móvil."}';exit;}
require_once __DIR__.'/includes/podcast-library.php';

function car_id(mixed $v): string {
    if(!is_string($v)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$v))sn_fail('Identificador no válido.');
    return $v;
}
function car_int(mixed $v,int $min,int $max):int {
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if($n===false)sn_fail('Página no válida.');
    return $n;
}
function car_art(string $url,array $show,array $ep,array $u):string {
    if($url===''||sn_is('imagen',$url,'pod-'.($show['id']??''))||sn_banned($show,$ep)||sn_domain($url))return '';
    if(preg_match('/^caratula\.php\?id=radio-[a-z0-9-]+$/D',$url))return $url;
    $key='pod-'.($show['id']??'');
    if(($show['logo']??'')===$url&&($entry=sn_art_files()[$key]??null)&&$entry[0]===$url)return 'caratula.php?id='.$key;
    if(($u['external_art']['enabled']??true)!==true||rp_ivoox_show($show)||rp_ivoox_host($url)||!radio_public_url($url,true))return '';
    $h=strtolower((string)parse_url($url,PHP_URL_HOST));
    if(parse_url($url,PHP_URL_PORT)!==null||sn_is('proveedor',$h)||!preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D',$h)||preg_match('/\.(?:local|internal|localhost|home|lan|test|invalid)$/D',$h))return '';
    return $url;
}
function car_show_allowed(array $s):bool {
    return isset($s['id'])&&!sn_banned($s)&&!sn_is('solo-web',$s['id'])&&!rp_ivoox_blocked($s);
}
function car_station_rows(array $u):array {
    $out=[];
    foreach(radio_dial(require __DIR__.'/stations.php') as $s){
        $s=sn_station($s);
        if(!empty($s['policy'])||!radio_public_url($s['url']??'',true))continue;
        $out[]=['id'=>$s['id'],'title'=>$s['name'],'subtitle'=>$s['category']??'',
            'type'=>$s['type']??'','url'=>$s['url'],'logo'=>car_art($s['logo']??'',[],[],$u)];
    }
    return $out;
}
function car_show_rows(array $u):array {
    $catalog=podcast_user_catalog($u);$out=[];
    foreach(($u['podcasts']??RADIO_DEFAULT_PODCASTS) as $id){
        $s=$catalog[$id]??null;if(!$s||!car_show_allowed($s))continue;
        $out[]=['id'=>$id,'title'=>radio_text($s['name']??'',160),'subtitle'=>'','logo'=>car_art($s['logo']??'',$s,[],$u)];
    }
    return $out;
}
function car_position(array $u,string $show,string $id):int {
    $p=$u['listening_point']??[];
    if(($p['show']??'')===$show&&($p['episode']??'')===$id)return empty($p['finished'])?max(0,(int)($p['position']??0)):0;
    $r=$u['episode_states'][$id]['progress']??[];
    if(($r['at']??0)<(time()-30*86400)*1000||!empty($r['finished']))return 0;
    return max(0,(int)($r['position']??0));
}
function car_episode(array $s,array $e,array $u,int $page=1,string $list=''):?array {
    $current=$u['podcast_index'][$s['id']??'']??null;
    if(($current&&!car_show_allowed($current))||!car_show_allowed($s)||sn_banned($s,$e)||!empty($e['restricted'])||!radio_public_url($e['url']??'',true)
        ||(rp_ivoox_host($e['url'])&&($GLOBALS['rpChoice']??'')!=='allow')
        ||!preg_match('/^[a-f0-9]{64}$/D',$e['id']??''))return null;
    $preview=!empty($e['preview'])||!empty($e['originals'])||podcast_ivoox_preview_file($e['url']);
    // Unknown iVoox feed duration must not be presented as a verified full episode.
    $check=!$preview&&podcast_ivoox_feed_audio($e['url']);
    $art=car_art($e['image']??'',$s,$e,$u)?:car_art($s['logo']??'',$s,$e,$u);
    $name=radio_text($s['name']??'',160);
    return ['id'=>$e['id'],'show'=>$s['id'],'title'=>radio_text($e['title']??'',240),'name'=>$name,
        'subtitle'=>($preview?'Adelanto · ':($check?'Posible adelanto · ':'' )).$name,
        'url'=>$e['url'],'logo'=>$art,'page'=>max(1,min(5000,$page)),'list'=>$list,
        'position'=>car_position($u,$s['id'],$e['id']),'publishedAt'=>is_int($e['publishedAt']??null)?$e['publishedAt']:null,
        'preview'=>$preview,'checkPreview'=>$check];
}
function car_feed(array $s,int $p):array {
    sn_show_guard($s);rp_check_ivoox($s);
    return sn_filter($s['id']==='mrr-radio'?mrr_page($s,$p,60):podcast_ivoox_labels(podcast_load($s,60),$s),$s);
}
function car_lists(array $u):array {
    return radio_podcast_library($u['id'],static fn(array &$state):array=>$state['lists']??[]);
}
function car_queue(array $u):array {
    $out=[];
    foreach(car_lists($u) as $l){
        if(empty($l['queue']))continue;
        foreach($l['episodes']??[] as $e){
            $r=car_episode($e['show']??[],$e,$u,(int)($e['page']??1),$l['id']);
            if($r){$r['queue']=true;$out[]=$r;}
        }
        break;
    }
    return $out;
}
// Quick access: saved favourites and the listener's own recent daily radio totals.
function car_favorites(array $u):array {
    $rows=radio_podcast_library($u['id'],static fn(array &$state):array=>array_values($state['favorites']??[]));
    $out=[];foreach($rows as $e){
        $r=car_episode($e['show']??[],$e,$u,(int)($e['page']??1));
        if($r)$out[]=$r;
    }
    return $out;
}
function car_habitual(array $u):array {
    $h=sn_home_data($u);if(empty($h['tracking']))return [];
    $rank=[];foreach($h['days']??[] as $d)foreach($d['stations']??[] as $id=>$n)
        $rank[$id]=($rank[$id]??0)+max(0,(int)$n);
    $rows=array_values(array_filter(car_station_rows($u),static fn($r)=>($rank[$r['id']]??0)>0));
    usort($rows,static fn($a,$b)=>$rank[$b['id']]<=>$rank[$a['id']]?:strcmp($a['id'],$b['id']));
    return array_slice($rows,0,12);
}
function car_resume_row(array $u):?array {
    $p=$u['listening_point']??null;
    if(!$p||!empty($p['finished'])||($p['position']??0)<=0)return null;
    return car_pick($u,$p['show'],$p['episode'],(int)$p['page'],(string)($p['list']??''));
}
function car_cached_feed(array $s):?array {
    // No network fetch on a catalogue-wide request. Limit reads and use the same
    // per-source cache identity as the web renderer. MRR has its own page cache.
    if(!car_show_allowed($s)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$s['id']))return null;
    $file=$s['id']==='mrr-radio'?
        sys_get_temp_dir().'/radioapp-mrr-v094-'.substr(hash('sha256',__DIR__.'/includes'),0,20).'/page-1.json':
        podcast_cache_file($s);
    if(!is_file($file)||is_link($file)||filesize($file)>16000000)return null;
    $data=json_decode((string)@file_get_contents($file),true);
    if(!is_array($data)||($data['format']??0)!==5||($data['show']['id']??'')!==$s['id']||
        !is_array($data['episodes']??null)||($data['fetched']??0)<time()-7*86400||
        !car_show_allowed($data['show']))return null;
    // The cache can contain iVoox metadata discovered during RSS normalization.
    // Re-check the current account and each episode before exposing it.
    return $s['id']==='mrr-radio'?sn_filter($data,$s):sn_filter(podcast_ivoox_labels($data,$s),$data['show']);
}
function car_cached_rows(array $u,?string $only=null):array {
    $rows=[];$catalog=podcast_user_catalog($u);$seen=[];$start=microtime(true);
    foreach(($u['podcasts']??RADIO_DEFAULT_PODCASTS) as $id){
        if($only!==null&&$id!==$only)continue;
        if(isset($seen[$id]))continue;
        if(count($seen)>=150||microtime(true)-$start>2.5)break;
        $seen[$id]=true;$s=$catalog[$id]??null;
        if(!$s||!car_show_allowed($s))continue;
        $feed=car_cached_feed($s);if(!$feed)continue;
        $fresh=[];$episodes=array_values(array_filter(array_slice($feed['episodes'],0,1000),
            static fn($e)=>is_array($e)&&is_int($e['publishedAt']??null)&&$e['publishedAt']>0&&$e['publishedAt']<=time()));
        usort($episodes,static fn($a,$b)=>$b['publishedAt']<=>$a['publishedAt']?:strcmp($a['id']??'',$b['id']??''));
        foreach($episodes as $e){
            if(count($fresh)>=24||microtime(true)-$start>2.5)break;
            $r=car_episode($feed['show'],$e,$u);if($r)$fresh[]=$r;
        }
        foreach($fresh as $r)$rows[$r['show'].'|'.$r['id']]=$r;
    }
    $rows=array_values($rows);
    usort($rows,static fn($a,$b)=>$b['publishedAt']<=>$a['publishedAt']?:strcmp($a['show'].'|'.$a['id'],$b['show'].'|'.$b['id']));
    return $rows;
}
function car_normal(string $s):string {
    $s=mb_strtolower($s,'UTF-8');
    $s=strtr($s,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
    return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$s)??'');
}
function car_query(string $q):array {
    $q=car_normal($q);$q=preg_replace('/ en sintonauta$/','',$q);
    $q=preg_replace('/^(?:pon|reproduce|escucha|quiero escuchar|play) +/','',$q);
    $q=preg_replace('/^(?:el |the )?(?:ultimo episodio de|latest episode of|podcast de|podcast) +/','',$q);
    $q=trim($q);$resume=in_array($q,['continuar','continua','continua mi podcast','seguir escuchando','resume','continuar escuchando'],true);
    return [$q,$resume];
}
function car_score(string $query,string $candidate):int {
    $candidate=car_normal($candidate);
    if($query===''||$candidate==='')return 0;
    if($query===$candidate)return 100;
    if(strlen($query)>=3&&str_contains(' '.$candidate.' ',' '.$query.' '))return 65;
    $words=explode(' ',$query);
    if(strlen($query)>=4&&count($words)>1){foreach($words as $w)if(!str_contains(' '.$candidate.' ',' '.$w.' '))return 0;return 45;}
    return 0;
}
function car_search(array $u,string $raw):array {
    [$q,$resume]=car_query($raw);$stations=car_station_rows($u);
    if($resume||$q===''){
        $r=car_resume_row($u);
        if($r)return ['items'=>[$r],'next'=>-1,'direct'=>true];
        if($resume)return ['items'=>[],'next'=>-1,'direct'=>false];
        return ['items'=>array_slice(car_habitual($u)?:$stations,0,1),'next'=>-1,'direct'=>true];
    }
    $found=[];$add=static function(array $row,int $score)use(&$found):void{
        if($score<=0)return;$key=($row['show']??'').'|'.$row['id'];
        if(!isset($found[$key])||$found[$key]['score']<$score)$found[$key]=['row'=>$row,'score'=>$score];
    };
    foreach($stations as $s)$add($s,max(car_score($q,$s['title']),car_score($q,$s['id'])));
    $shows=car_show_rows($u);$cached=car_cached_rows($u);$latest=[];
    foreach($cached as $r){$latest[$r['show']]??=$r;$add($r,car_score($q,$r['title']));}
    $exact=[];foreach($shows as $s){$score=car_score($q,$s['title']);if($score===100)$exact[]=$s['id'];
        if($score&&isset($latest[$s['id']]))$add($latest[$s['id']],$score);
    }
    // A precise, unambiguous podcast name can fetch just that one RSS if cold.
    if(count($exact)===1&&!isset($latest[$exact[0]])){
        try{$s=radio_subscribed($u,$exact[0]);if(car_show_allowed($s)){
            $f=car_feed($s,1);$c=[];
            foreach($f['episodes']??[] as $e){if(($e['publishedAt']??0)>time())continue;
                $r=car_episode($f['show'],$e,$u);if($r)$c[]=$r;}
            usort($c,static fn($a,$b)=>($b['publishedAt']??0)<=>($a['publishedAt']??0));
            if($c)$add($c[0],100);
        }}catch(Throwable $ignored){}
    }
    $rows=array_values($found);
    usort($rows,static fn($a,$b)=>$b['score']<=>$a['score']?:strcmp(($a['row']['show']??'').'|'.$a['row']['id'],($b['row']['show']??'').'|'.$b['row']['id']));
    // Do not autoplay an ambiguous query or invent a station.
    $direct=count($rows)>0&&($rows[0]['score']>=65)&&(count($rows)===1||$rows[0]['score']>$rows[1]['score']);
    return ['items'=>array_map(static fn($v)=>$v['row'],array_slice($rows,0,25)),'next'=>-1,'direct'=>$direct];
}
function car_pick(array $u,string $show,string $id,int $page,string $list):?array {
    if($list!==''){
        if(!preg_match('/^[a-f0-9]{24}$/D',$list))sn_fail('Lista no válida.');
        $lists=car_lists($u);$e=$lists[$list]['episodes'][$id]??null;
        if(!$e||($e['show']['id']??'')!==$show)return null;
        $r=car_episode($e['show'],$e,$u,(int)($e['page']??$page),$list);
        if($r)$r['queue']=!empty($lists[$list]['queue']);
        return $r;
    }
    // Check consent before any feed fetch. Preserve each saved source separately.
    $e=radio_podcast_library($u['id'],static fn(array &$state):?array=>radio_saved_podcast($state,$show)[$id]??null);
    if($e)return car_episode($e['show']??[],$e,$u,(int)($e['page']??$page));
    try{
        $s=radio_subscribed($u,$show);
        if(!car_show_allowed($s))return null;
        $e=radio_playlist_episode($s,['episode'=>$id,'page'=>$page]);
    }catch(RadioAccountError $err){if(in_array($err->getCode(),[403,404,409],true))return null;throw $err;}
    return car_episode($e['show']??[],$e,$u,(int)($e['page']??$page));
}
function car_page(array $rows,int $offset):array {
    return ['items'=>array_values(array_slice($rows,$offset,25)),'next'=>count($rows)>$offset+25?$offset+25:-1];
}
function car_context(array $u):array {
    $h=sn_home_data($u);
    return ['csrf'=>$_SESSION['csrf'],'tracking'=>$h['tracking'],'epoch'=>$h['epoch'],'policy'=>(int)($GLOBALS['snPolicy']['changed']??0),
        'ivoox'=>$GLOBALS['rpChoice'],'cleared'=>(int)($u['history_cleared']??0),'clock'=>(int)(microtime(true)*1000)];
}
try {
    $u=radio_listener();
    if($op==='sync'){
        radio_csrf();
        $context=car_context($u);
        foreach(['cleared','policy','ivoox'] as $k)if((string)$context[$k]!==($_POST[$k]??null))sn_fail('La sesión o las preferencias han cambiado. Selecciona de nuevo.',409);
        // Existing handlers validate and deduplicate events, enforce consent/epoch,
        // protect deleted history and reject invalid episode positions.
        if(isset($_POST['batch'])&&$context['tracking']&&$context['epoch']===($_POST['epoch']??null))
            sn_home_action(['operation'=>'record','epoch'=>$_POST['epoch'],'batch'=>$_POST['batch']]);
        $pointAccepted=true;
        if(isset($_POST['point'])){
            try{radio_save_listening_point($_POST['point']);}
            catch(RadioAccountError $err){
                if(!in_array($err->getCode(),[403,404],true))throw $err;
                $pointAccepted=false;
            }
        }
        $out=['ok'=>true,'pointAccepted'=>$pointAccepted,'tracking'=>$context['tracking'],'epoch'=>$context['epoch']];
    }else{
        $context=$op==='select'?car_context($u):null;
        session_write_close();
        $offset=car_int($_GET['offset']??0,0,5000);
        switch($op){
            case 'stations':$out=car_page(car_station_rows($u),$offset);break;
            case 'shows':$out=car_page(car_show_rows($u),$offset);break;
            case 'queue':$out=car_page(car_queue($u),$offset);break;
            case 'news':$out=['items'=>array_slice(car_cached_rows($u),0,25),'next'=>-1];break;
            case 'habitual':$out=car_page(car_habitual($u),$offset);break;
            case 'favorites':$out=car_page(car_favorites($u),$offset);break;
            case 'search':
                $q=$_POST['q']??null;if(!is_string($q)||strlen($q)>600||!mb_check_encoding($q,'UTF-8'))sn_fail('Búsqueda no válida.');
                $out=car_search($u,$q);break;
            case 'episodes':
                $show=car_id($_GET['show']??null);$page=car_int($_GET['page']??1,1,5000);
                $s=radio_subscribed($u,$show);$feed=car_feed($s,$page);$rows=[];
                foreach($feed['episodes'] as $e){$r=car_episode($feed['show'],$e,$u,$show==='mrr-radio'?$page:1);if($r)$rows[]=$r;}
                $out=car_page($rows,$offset);$out['nextPage']=$show==='mrr-radio'&&!empty($feed['has_more'])&&$page<5000?$page+1:-1;break;
            case 'resume':
                $r=car_resume_row($u);
                $out=['items'=>$r?[$r]:[],'next'=>-1];break;
            case 'select':
                $r=null;
                if(isset($_GET['station'])){
                    $id=car_id($_GET['station']);
                    $dial=car_station_rows($u);$step=$_GET['step']??'';
                    if(!in_array($step,['','next','prev'],true))sn_fail('Acción no válida.');
                    foreach($dial as $i=>$row)if($row['id']===$id){
                        if($step==='')$r=$row;
                        elseif(count($dial)>1)$r=$dial[($i+($step==='next'?1:-1)+count($dial))%count($dial)];
                        break;
                    }
                }else{
                    $show=car_id($_GET['show']??null);$id=car_id($_GET['episode']??null);
                    $page=car_int($_GET['page']??1,1,5000);$list=$_GET['list']??'';
                    if(!is_string($list)||($list!==''&&!preg_match('/^[a-f0-9]{24}$/D',$list)))sn_fail('Lista no válida.');
                    $step=$_GET['step']??(($_GET['next']??'')==='1'?'next':'');
                    if(!in_array($step,['','next','prev'],true))sn_fail('Acción no válida.');
                    if($step!==''&&$list!==''){
                        $queue=car_queue($u);
                        foreach($queue as $i=>$row)if($row['list']===$list&&$row['id']===$id&&$row['show']===$show){
                            $r=$queue[$i+($step==='next'?1:-1)]??null;break;
                        }
                    }elseif($step!=='')sn_fail('Lista no válida.');
                    else $r=car_pick($u,$show,$id,$page,$list);
                    if($r&&!empty($r['checkPreview'])){
                        // Conservative if the editor cannot confirm a full enclosure.
                        $s=podcast_user_catalog($u)[$r['show']]??null;
                        $result=$s&&car_show_allowed($s)?podcast_check_preview($s,$r['id']):null;
                        $r['preview']=$result!==false;
                        $r['subtitle']=($r['preview']?'Posible adelanto · ':'').$r['name'];
                    }
                }
                if(!$r)sn_fail('El contenido ya no está disponible.',404);
                $context['clock']=(int)(microtime(true)*1000);$out=['item'=>$r,'context'=>$context];break;
        }
    }
    echo json_encode($out,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(Throwable $err){
    if(!$err instanceof RadioAccountError)error_log('Sintonauta Auto: '.$op.' '.get_class($err).' '.basename($err->getFile()).':'.$err->getLine());
    radio_json_error($err);
}
