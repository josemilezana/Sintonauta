<?php
// SPDX-License-Identifier: AGPL-3.0-only
declare(strict_types=1);
// Experimental Android Auto bridge. Install only on the test server.
// No media proxy, new database, account fields or provider search.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$op=$_GET['op']??'';
$method=$_SERVER['REQUEST_METHOD']??'';
if(!is_string($op)||!in_array($op,['stations','shows','episodes','resume','queue','select','sync'],true)
    || array_diff(array_keys($_GET),['op','show','episode','page','offset','list','station','next'])
    || ($op==='sync'?$method!=='POST':$method!=='GET')
    || array_diff(array_keys($_POST),['csrf','epoch','cleared','policy','ivoox','batch','point'])) {
    http_response_code(400);echo '{"error":"Solicitud no válida."}';exit;
}
// The common authentication dispatcher must treat this as an API request,
// not a login form POST. The marker is internal (the public query whitelist
// above rejects incoming directory/account/action parameters).
$_GET['directory']='car-dev';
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
        if(isset($_POST['point']))radio_save_listening_point($_POST['point']);
        $out=['ok'=>true,'tracking'=>$context['tracking'],'epoch'=>$context['epoch']];
    }else{
        $context=$op==='select'?car_context($u):null;
        session_write_close();
        $offset=car_int($_GET['offset']??0,0,5000);
        switch($op){
            case 'stations':$out=car_page(car_station_rows($u),$offset);break;
            case 'shows':$out=car_page(car_show_rows($u),$offset);break;
            case 'queue':$out=car_page(car_queue($u),$offset);break;
            case 'episodes':
                $show=car_id($_GET['show']??null);$page=car_int($_GET['page']??1,1,5000);
                $s=radio_subscribed($u,$show);$feed=car_feed($s,$page);$rows=[];
                foreach($feed['episodes'] as $e){$r=car_episode($feed['show'],$e,$u,$show==='mrr-radio'?$page:1);if($r)$rows[]=$r;}
                $out=car_page($rows,$offset);$out['nextPage']=$show==='mrr-radio'&&!empty($feed['has_more'])&&$page<5000?$page+1:-1;break;
            case 'resume':
                $p=$u['listening_point']??null;$r=null;
                if($p&&!$p['finished']&&($p['position']??0)>0)
                    $r=car_pick($u,$p['show'],$p['episode'],(int)$p['page'],(string)($p['list']??''));
                $out=['items'=>$r?[$r]:[],'next'=>-1];break;
            case 'select':
                $r=null;
                if(isset($_GET['station'])){
                    $id=car_id($_GET['station']);
                    foreach(car_station_rows($u) as $row)if($row['id']===$id){$r=$row;break;}
                }else{
                    $show=car_id($_GET['show']??null);$id=car_id($_GET['episode']??null);
                    $page=car_int($_GET['page']??1,1,5000);$list=$_GET['list']??'';
                    if(!is_string($list)||($list!==''&&!preg_match('/^[a-f0-9]{24}$/D',$list)))sn_fail('Lista no válida.');
                    if(($_GET['next']??'')==='1'&&$list!==''){
                        $after=false;
                        foreach(car_queue($u) as $row){
                            if($after){$r=$row;break;}
                            if($row['list']===$list&&$row['id']===$id&&$row['show']===$show)$after=true;
                        }
                    }else $r=car_pick($u,$show,$id,$page,$list);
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
