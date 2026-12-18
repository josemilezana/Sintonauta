<?php
// SPDX-License-Identifier: AGPL-3.0-only
declare(strict_types=1);
// Isolated endpoint fixtures. No production config, state, sessions, or network.
$target=sys_get_temp_dir().'/sintonauta-car-dev-'.bin2hex(random_bytes(6));
mkdir($target.'/includes',0700,true);
copy(__DIR__.'/../radio-app/car-dev104.php',$target.'/car-dev104.php');
file_put_contents($target.'/stations.php','<?php return [];');
file_put_contents($target.'/includes/podcast-library.php','<?php');
file_put_contents($target.'/includes/auth.php',<<<'FIX'
<?php
// Model the real auth.php dispatch gate: without the internal API marker,
 // a POST from an authenticated account is rejected as a second login.
if(($_GET['directory']??'')!=='car-dev104')throw new RuntimeException('API routing marker missing');
class RadioAccountError extends RuntimeException {}
function sn_fail($m,$n=400){throw new RadioAccountError($m,$n);}
function radio_json_error($e){echo json_encode(['error'=>$e->getMessage(),'status'=>$e->getCode()]);exit;}
$guest=false;$access=!getenv('CAR_DENY');$showGate=false;$rpChoice=getenv('CAR_IVO')?:'deny';$snPolicy=['changed'=>10];
$_SESSION=['csrf'=>str_repeat('c',64)];
define('RADIO_DEFAULT_PODCASTS',['hist','other','blocked']);
function radio_csrf(){if(($_POST['csrf']??'')!==$_SESSION['csrf'])sn_fail('CSRF',403);}
function show_fixture($id){return ['id'=>$id,'name'=>ucfirst($id),'provider'=>$id==='blocked'?'ivoox':'podcastindex','logo'=>''];}
function episode_fixture($id,$show){return ['id'=>str_repeat($id,64),'title'=>'Episode '.$id,'url'=>'https://publisher.example/'.$id.'.mp3','publishedAt'=>time()-100-ord($id),'show'=>show_fixture($show),'page'=>1];}
function radio_listener(){return ['id'=>'fixture','podcasts'=>RADIO_DEFAULT_PODCASTS,'history_cleared'=>5,'external_art'=>['enabled'=>false],
    'home'=>['tracking'=>!getenv('CAR_NO_TRACK'),'epoch'=>'epoch1','days'=>[['stations'=>['rne3'=>90,'rne1'=>10]]]],
    'listening_point'=>['episode'=>str_repeat('a',64),'show'=>'hist','page'=>1,'position'=>123,'finished'=>false,'list'=>str_repeat('b',24)]];}
function podcast_user_catalog($u){return array_combine(RADIO_DEFAULT_PODCASTS,array_map('show_fixture',RADIO_DEFAULT_PODCASTS));}
function sn_banned($s,$e=[]){return false;}
function sn_is($type,...$v){return false;}
function sn_domain($url){return false;}
function rp_ivoox_show($s){return ($s['provider']??'')==='ivoox';}
function rp_ivoox_host($url){return str_contains($url,'ivoox.com');}
function rp_ivoox_blocked($s){return rp_ivoox_show($s)&&$GLOBALS['rpChoice']!=='allow';}
function sn_art_files(){return [];}
function radio_text($s,$n){return substr($s,0,$n);}
function radio_public_url($u,$https=false){return str_starts_with($u,'https://')?$u:'';}
function podcast_ivoox_preview_file($u){return false;}
function podcast_ivoox_feed_audio($u){return false;}
function podcast_cache_file($s){return __DIR__.'/../cache-'.$s['id'].'.json';}
function podcast_ivoox_labels($f,$s){return $f;}
function sn_filter($f,$s){return $f;}
function sn_show_guard($s){if(rp_ivoox_blocked($s))throw new RuntimeException('Provider blocked');}
function rp_check_ivoox($s){sn_show_guard($s);}
function podcast_load($s,$ttl){return ['show'=>$s,'episodes'=>[episode_fixture('d',$s['id'])]];}
foreach(RADIO_DEFAULT_PODCASTS as $id){
    $s=show_fixture($id);$e=episode_fixture($id==='hist'?'a':($id==='other'?'b':'c'),$id);
    file_put_contents(podcast_cache_file($s),json_encode(['show'=>$s,'episodes'=>[$e],'format'=>5,'fetched'=>time()]));
}
function radio_dial($s){return [
    ['id'=>'rne1','name'=>'Radio Nacional','category'=>'Generalistas','url'=>'https://radio.example/1','logo'=>'caratula.php?id=radio-rne1'],
    ['id'=>'rne3','name'=>'Radio 3','category'=>'Música','url'=>'https://radio.example/4'],
    ['id'=>'bad','name'=>'Blocked','url'=>'https://radio.example/2','policy'=>'web'],
    ['id'=>'http','name'=>'Insecure','url'=>'http://radio.example/3']];}
function sn_station($s){return $s;}
function radio_podcast_library($id,$fn){$list=str_repeat('b',24);$s=['favorites'=>[episode_fixture('a','hist'),episode_fixture('c','blocked')],'lists'=>[$list=>['id'=>$list,'queue'=>true,'episodes'=>[
    str_repeat('a',64)=>episode_fixture('a','hist'),str_repeat('b',64)=>episode_fixture('b','other'),
    str_repeat('c',64)=>episode_fixture('c','blocked')]]]];return $fn($s);}
function radio_saved_podcast($state,$show){return [];}
function radio_subscribed($u,$id){if(!in_array($id,$u['podcasts'],true))sn_fail('No subscription',404);return show_fixture($id);}
function radio_playlist_episode($s,$fields){if(rp_ivoox_blocked($s))throw new RuntimeException('Consent checked too late');return episode_fixture($fields['episode'][0],$s['id']);}
function sn_home_data($u){return $u['home'];}
function sn_home_action($f){file_put_contents(__DIR__.'/../recorded',json_encode($f));return [];}
function radio_save_listening_point($p){file_put_contents(__DIR__.'/../point',$p);return [];}
FIX);
file_put_contents($target.'/runner.php',<<<'RUN'
<?php
$_GET=json_decode($argv[1],true);$_POST=json_decode($argv[2],true);
$_SERVER['REQUEST_METHOD']=$_POST?'POST':'GET';
require __DIR__.'/car-dev104.php';
RUN);
function check(bool $ok,string $description):void{if(!$ok)throw new RuntimeException($description);echo "OK: $description\n";}
function run_car(array $query,array $post=[],array $environment=[]):array{
    global $target;
    $pipes=[];
    $proc=proc_open([PHP_BINARY,$target.'/runner.php',json_encode($query),json_encode($post)],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$environment+$_ENV);
    fclose($pipes[0]);$result=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($proc)!==0||$errors!=='')throw new RuntimeException($errors);
    return json_decode($result,true,512,JSON_THROW_ON_ERROR);
}
try{
    $r=run_car(['op'=>'stations']);check(count($r['items'])===2&&$r['items'][0]['logo']==='caratula.php?id=radio-rne1','Allowed station and local artwork only');
    $r=run_car(['op'=>'select','station'=>'rne1','step'=>'next']);
    check($r['item']['id']==='rne3','Radio next uses personal dial order');
    $r=run_car(['op'=>'select','station'=>'rne1','step'=>'prev']);
    check($r['item']['id']==='rne3','Radio previous wraps in personal dial');
    $r=run_car(['op'=>'habitual']);
    check(array_column($r['items'],'id')===['rne3','rne1'],'Habitual stations ranked without global user data');
    $r=run_car(['op'=>'habitual'],[],['CAR_NO_TRACK'=>'1']);
    check($r['items']===[],'History opt-out suppresses habitual ranking');
    $r=run_car(['op'=>'favorites']);
    check(array_column($r['items'],'show')===['hist'],'Favorites exclude restricted provider');
    $r=run_car(['op'=>'news']);
    check(array_column($r['items'],'show')===['hist','other'],'News ordered by date, scoped to subscriptions and consent');
    $r=run_car(['op'=>'search'],['q'=>'Pon RADIO NACIONAL en Sintonauta']);
    check($r['direct']&&$r['items'][0]['id']==='rne1','Voice exact station');
    $r=run_car(['op'=>'search'],['q'=>'radio']);
    check(!$r['direct']&&count($r['items'])===2,'Ambiguous voice never selects a random station');
    $r=run_car(['op'=>'search'],['q'=>'Último episodio de Hist']);
    check($r['direct']&&$r['items'][0]['show']==='hist','Accented voice selects latest podcast episode');
    $r=run_car(['op'=>'search'],['q'=>'blocked']);
    check(!$r['direct']&&$r['items']===[],'Voice does not reveal forbidden content');
    $r=run_car(['op'=>'search'],['q'=>'continúa mi podcast']);
    check($r['direct']&&$r['items'][0]['position']===123,'Voice resume');
    $r=run_car(['op'=>'search'],['q'=>'radio'],['CAR_DENY'=>'1']);
    check(isset($r['error']),'Anonymous voice query denied');
    $r=run_car(['op'=>'search','q'=>'radio']);
    check(isset($r['error']),'Voice query must be POST, not URL');
    $r=run_car(['op'=>'shows']);check(array_column($r['items'],'id')===['hist','other'],'Blocked provider omitted before browsing');
    $r=run_car(['op'=>'shows'],[],['CAR_DENY'=>'1']);check(isset($r['error']),'Anonymous catalogue denied');
    $r=run_car(['op'=>'queue']);check(array_column($r['items'],'show')===['hist','other'],'Queue order and consent preserved');
    $r=run_car(['op'=>'resume']);check($r['items'][0]['position']===123,'Resume saved point');
    $r=run_car(['op'=>'select','show'=>'hist','episode'=>str_repeat('a',64),'page'=>'1','list'=>str_repeat('b',24),'next'=>'1']);
    check($r['item']['show']==='other'&&$r['item']['queue']===true&&$r['context']['epoch']==='epoch1','Ordered next and session context');
    $r=run_car(['op'=>'select','show'=>'other','episode'=>str_repeat('b',64),'page'=>'1','list'=>str_repeat('b',24),'step'=>'prev']);
    check($r['item']['show']==='hist'&&$r['item']['queue']===true,'Queue previous preserves source and order');
    $r=run_car(['op'=>'select','show'=>'blocked','episode'=>str_repeat('c',64)]);
    check(isset($r['error']),'No denied provider feed request');
    $post=['csrf'=>str_repeat('c',64),'epoch'=>'epoch1','cleared'=>'5','policy'=>'10','ivoox'=>'deny','batch'=>'[]','point'=>'{}'];
    $r=run_car(['op'=>'sync'],$post,['CAR_NO_TRACK'=>'1']);
    check(!file_exists($target.'/recorded')&&file_exists($target.'/point')&&$r['ok'],'Opt-out preserves single resume point but suppresses statistics');
    unlink($target.'/point');
    $r=run_car(['op'=>'sync'],array_replace($post,['cleared'=>'4']));
    check(isset($r['error'])&&!file_exists($target.'/recorded')&&!file_exists($target.'/point'),'Cleared history not recreated');
    $r=run_car(['op'=>'sync'],array_replace($post,['csrf'=>'invalid']));
    check(isset($r['error'])&&!file_exists($target.'/recorded'),'CSRF rejected');
    $r=run_car(['op'=>'sync'],$post);
    check($r['ok']&&file_exists($target.'/recorded'),'Delegates recording to existing handler');
}finally{
    foreach(glob($target.'/includes/*') as $f)unlink($f);rmdir($target.'/includes');
    foreach(glob($target.'/*') as $f)unlink($f);rmdir($target);
}
