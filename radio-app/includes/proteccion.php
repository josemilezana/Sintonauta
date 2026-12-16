<?php
declare(strict_types=1);
// SPDX-License-Identifier: AGPL-3.0-only
const SN_TERMS='1.0.1-20261214';
function sn_fail(string $m,int $n=400): never {throw new RadioAccountError($m,$n);}
function sn_text(array $a,string $k,int $n=200):string {
 $s=$a[$k]??'';
 if(!is_string($s)||strlen($s)>$n||preg_match('/[\x00-\x1f\x7f]/u',$s)!==0)sn_fail('Revisa el campo '.$k.'.');
 return trim($s);
}
function sn_days(array $d,string $key,int $default):int{return max(1,min(365,(int)($d['legal'][$key]??$default)));}
function sn_accept(array &$u):void{
 if(($u['terms']['version']??'')!==SN_TERMS){
  $u['terms']=['version'=>SN_TERMS,'at'=>time()];$u['terms_history'][]=$u['terms'];
 }
}
function sn_guestless():void{
 if(!empty($_SESSION['guest'])){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));}
}
function sn_label():string{
 $s=$_SERVER['HTTP_USER_AGENT']??'';
 return match(true){str_contains($s,'wv)')=>'Aplicación Android',str_contains($s,'Android')=>'Navegador Android',str_contains($s,'iPhone')=>'iPhone',str_contains($s,'iPad')=>'iPad',str_contains($s,'Macintosh')=>'Mac',str_contains($s,'Windows')=>'Windows',default=>'Navegador'};
}
function sn_check_session(array $d):bool{
 if(empty($_SESSION['sn_session']))return true;
 $s=$d['sessions'][$_SESSION['sn_session']]??[];
 return ($s['uid']??'')===($_SESSION['user_id']??null)&&($s['until']??0)>time()&&($s['version']??0)===($_SESSION['user_version']??null);
}
function sn_track(array &$data,array $u):void{
 $now=time(); $id=$_SESSION['sn_session']??bin2hex(random_bytes(16));
 if(isset($data['sessions'][$id]) && $data['sessions'][$id]['at']>$now-180)return;
 $dh=$_SESSION['device_hash']??null;
 $data=radio_accounts_edit(static function(array &$d) use($id,$u,$now,$dh){
  $current=radio_actor($d);
  if($current['id']!==$u['id'])sn_fail('Vuelve a entrar.',401);
  if($dh)foreach($d['sessions']??[] as $k=>$s)if($k!==$id&&$s['device']===$dh)unset($d['sessions'][$k]);
  $d['sessions'][$id]=['uid'=>$u['id'],'version'=>$u['version'],'at'=>$now,'until'=>min($now+43200,$_SESSION['started']+604800),'label'=>sn_label(),'device'=>$dh];
  if($dh&&isset($d['devices'][$dh]))$d['devices'][$dh]['label']=sn_label();
  return $d;
 });
 $_SESSION['sn_session']=$id;
}
function sn_sessions(array $d,array $u):array {
 $out=[];$seen=[];
 foreach($d['sessions']??[] as $k=>$s){
  if($s['uid']!==$u['id']||$s['version']!==$u['version']||$s['until']<=time())continue;
  $key=$s['device'];if($key&&!radio_device_valid($d,$d['devices'][$key]??null))continue;
  if($key)$seen[$key]=1;
  $out[]=['id'=>$k,'actual'=>$k===($_SESSION['sn_session']??''),'nombre'=>$s['label'],'ultima'=>$s['at'],'recordado'=>(bool)$key,'vence'=>$d['devices'][$key]['expires']??$s['until']];
 }
 foreach($d['devices']??[] as $k=>$s)if($s['uid']===$u['id']&&!isset($seen[$k])&&radio_device_valid($d,$s))
  $out[]=['id'=>'r'.hash('sha256','device-'.$k),'actual'=>false,'nombre'=>$s['label']??'Equipo recordado','ultima'=>null,'recordado'=>true,'vence'=>$s['expires']];
 return $out;
}
function sn_reauth(array $f):void {
 radio_accounts_edit(static function(array &$d)use($f){
  $u=radio_actor($d);
  if(!radio_request_limit($d,'sensitive',$u['id'],20,900))return new RadioAccountError('Espera unos minutos antes de volver a intentarlo.',429);
  if(!is_string($f['confirm_password']??null)||!password_verify($f['confirm_password'],$u['password_hash']))return new RadioAccountError('Comprueba tu contraseña actual.',403);
  return true;
 });
}
function sn_policy(array $d):array {return $d['content_policy']??['rules'=>[],'changed'=>0];}
function sn_rules(string $str):array {
 if(strlen($str)>48000)sn_fail('La lista es demasiado larga.');
 $rules=[];
 foreach(preg_split('/\R/u',$str) as $i=>$line){
  if(trim($line)==='')continue;
  [$type,$value,$proof]=array_pad(array_map('trim',explode('|',$line,3)),3,'');
  if(!in_array($type,['emisora','dominio','feed','podcast','episodio','imagen','proveedor','sin-descarga','descarga','arte','solo-web'],true)||$value===''||strlen($value)>2000||strlen($proof)>350||preg_match('/[\x00-\x1f]/',$line)||strpbrk($value,"?#@"))sn_fail('Regla incorrecta o con datos privados en la línea '.($i+1).'. Usa un identificador o una URL sin parámetros.');
  if(in_array($type,['arte','descarga'],true)&&$proof==='')sn_fail('Anota la referencia que acredita el permiso en la línea '.($i+1).'.');
  if(in_array($type,['arte','descarga','dominio','sin-descarga'],true)){
   $value=strtolower(trim($value,'.'));
   if(!preg_match('/^(?:[a-z0-9][a-z0-9-]*\.)+[a-z]{2,63}$/D',$value))sn_fail('Escribe solo un dominio válido en la línea '.($i+1).'.');
   if(in_array($type,['arte','descarga'])&&rp_ivoox_host('https://'.$value))sn_fail('iVoox solo admite escucha en línea.');
  }
  $rules[]=[$type,$value,$proof];
 }
 return $rules;
}
function sn_is(string $type,string ...$values):bool {
 foreach(($GLOBALS['snPolicy']['rules']??[]) as [$kind,$term]){
  if($kind!==$type)continue;
  foreach($values as $v)if($v!==''&&($v===$term||(str_contains($v,'://')?preg_split('/[?#]/',$v)[0]===$term:strcasecmp($v,$term)===0)))return true;
 }
 return false;
}
function sn_domain(string $url,string $kind='dominio'):bool{
 $h=strtolower(rtrim((string)parse_url($url,PHP_URL_HOST),'.'));
 foreach(($GLOBALS['snPolicy']['rules']??[]) as [$k,$s]){
  if($kind===$k&&($h===$s||(!in_array($kind,['arte','descarga'])&&str_ends_with($h,'.'.$s))))return true;
 }
 return false;
}
function sn_banned(array $show,array $ep=[]):bool{
 $provider=$show['provider']??'';
 if(rp_ivoox_show($show)||rp_ivoox_host($ep['url']??''))$provider='ivoox';
 if(sn_is('proveedor',$provider,$show['meta']['host']??'')||sn_is('podcast',$show['id']??'',$show['name']??'',$show['web']??'')||
    sn_is('feed',$show['feed']??'')||sn_is('episodio',$ep['id']??'',$ep['title']??'',$ep['web']??'',$ep['url']??'',$ep['sourceAudioUrl']??'',$ep['sourceAudioTarget']??''))return true;
 foreach([$show['feed']??'',$show['web']??'',$ep['url']??'',$ep['web']??'',$ep['sourceAudioUrl']??'',$ep['sourceAudioTarget']??''] as $url)if(sn_domain($url))return true;
 return false;
}
function sn_audio(array $show,array $ep):bool{
 $url=$ep['url']??'';
 return empty($ep['restricted'])&&empty($ep['sourceAudioUrl'])&&!empty($url)&&radio_public_url($url,true)!==''&&!rp_ivoox_show($show)&&!rp_ivoox_host($url)&&!sn_banned($show,$ep)
   &&sn_domain($url,'descarga')&&!sn_domain($url,'sin-descarga')&&!sn_is('solo-web',$show['id']??'');
}
function sn_show_guard(array $s):void{
 if(sn_banned($s)||sn_is('solo-web',$s['id']??''))sn_fail('Fuente suspendida en esta instalación.',403);
}
function sn_station(array $s):array{
 $v=[$s['id']??'',$s['name']??'',$s['url']??'',$s['web']??''];
 $blocked=sn_is('emisora',...$v)||sn_is('proveedor',...$v)||sn_domain($v[2])||sn_domain($v[3])||rp_ivoox_host($v[2]);
 $h=strtolower((string)parse_url($v[2],PHP_URL_HOST));
 $onda=$v[0]==='onda'||str_contains($h,'ondacero.es')||preg_match('/^onda cero\b/i',$v[1]);
 $kiss=$v[0]==='kiss'||str_contains($h,'kissfmradio.')||preg_match('/^kiss fm\b/i',$v[1]);
 if($onda)$s['web']='https://www.ondacero.es/';
 if($kiss)$s['web']='https://www.kissfm.es/';
 if($blocked||$onda||$kiss||sn_is('solo-web',...$v)||!str_starts_with($v[2],'https://')){
  $s['policy']=$blocked?'blocked':'web';$s['url']='';unset($s['alternate']);if($blocked||sn_domain($s['web']??''))$s['web']='';
 }
 // Do not fail over to another endpoint if the provider refuses playback.
 unset($s['alternate']);
 $img=$s['logo']??'';
 $key='radio-'.$v[0];
 $local=sn_art_files()[$key]??null;
 $s['logo']='';
 if(!$blocked&&!sn_is('imagen',$img,$key)&&!sn_domain($img)&&!rp_ivoox_host($img)){
  if($local&&$img===$local[0])$s['logo']='caratula.php?id='.$key;
  elseif(radio_public_url($img,true)!=='')$s['logo']=$img;
 }
 return $s;
}
function sn_public_policy():array{
 return ['rules'=>array_map(static fn($r)=>array_slice($r,0,2),$GLOBALS['snPolicy']['rules']??[]),'changed'=>$GLOBALS['snPolicy']['changed']??0];
}
function sn_clean(array &$d):void{
 $now=time(); $d['privacy_start']??=$now;
 foreach(($d['sessions']??[]) as $k=>$s)if($s['until']<=$now||($d['users'][$s['uid']]['version']??null)!==$s['version'])unset($d['sessions'][$k]);
 foreach(($d['invites']??[]) as $k=>$r)if(!empty($r['v101'])&&$r['expires']+86400*sn_days($d,'expires',7)<$now)unset($d['invites'][$k]);
 foreach(($d['mail_changes']??[]) as $k=>$s)if($s['expires']<=$now)unset($d['mail_changes'][$k]);
 foreach($d['users'] as &$u){
  if(isset($u['consent_log']))$u['consent_log']=array_values(array_filter($u['consent_log'],static fn($r)=>$r['at']>=$now-86400*sn_days($d,'evidence',180)));
 }
 unset($u);
}
function sn_site(array &$d,array $f):array{
 $v=[];foreach(['responsable'=>120,'contacto'=>254,'politica'=>1024,'source_url'=>1024,'ip_contact'=>254,'country'=>80,'hosting'=>220,'address'=>300,'extra'=>800,'logs'=>300,'backups'=>300,'url'=>500,'processors'=>500] as $k=>$n)$v[$k]=sn_text($f,$k,$n);
 if(!$v['responsable']||!rp_valid_email($v['contacto']))sn_fail('Indica responsable y correo público de contacto.');
 if($v['ip_contact']&&!rp_valid_email($v['ip_contact']))sn_fail('Correo de reclamaciones no válido.');
 foreach(['politica','source_url','url'] as $k)if($v[$k]&&!rp_https($v[$k]))sn_fail('Indica una URL HTTPS válida.');
 foreach(['expires'=>7,'cache'=>7,'evidence'=>180] as $k=>$default){
  $v[$k]=filter_var($f[$k]??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]]);
  if(!$v[$k])sn_fail('Los plazos deben estar entre 1 y 365 días.');
 }
 $v['updated']=time();if($v['ip_contact']&&!rp_valid_email($v['ip_contact']))sn_fail('Correo incorrecto.');
 $d['legal']=$v;$d['site_privacy']=array_intersect_key($v,array_flip(['responsable','contacto','politica','source_url']));
 return ['ok'=>true];
}

function sn_terms(array $f):void {
 if(($f['terms']??null)!==SN_TERMS)sn_fail('Lee y acepta las condiciones de uso vigentes para crear la cuenta.');
}
function sn_clear_user(array &$d,string $id):void{
 foreach(['devices','sessions','resets'] as $name)foreach($d[$name]??[] as $k=>$row)
  if(($row['uid']??$row['user']??null)===$id)unset($d[$name][$k]);
 unset($d['mail_changes'][$id]);
 ++$d['users'][$id]['version'];
}
function sn_remove(array $f):array{
 $id=sn_text($f,'uid',32);
 if(!preg_match('/^[0-9a-f]{32}$/D',$id))sn_fail('Cuenta no válida.');
 $file=dirname(RADIO_ACCOUNTS_FILE).'/podcasts-'.$id;
 $lock=@fopen($file.'.lock','c');
 if(!$lock||!flock($lock,LOCK_EX))sn_fail('Colección ocupada.',503);
 try{
  // Fail closed on partial failure. The request remains available to retry.
  radio_accounts_edit(static function(array &$d)use($id,$f){
   radio_actor($d,true); $u=$d['users'][$id]??null;
   if(!$u||$u['role']==='admin'||empty($u['deletion_requested'])||(string)$u['deletion_requested']!==($f['when']??null))sn_fail('Solicitud no disponible.',409);
   sn_clear_user($d,$id);$d['users'][$id]['active']=false;
  });
  if(is_link($file.'.php')||(file_exists($file.'.php')&&!@unlink($file.'.php')))sn_fail('Cuenta bloqueada. Revisa permisos y reintenta la supresión.',503);
  return radio_accounts_edit(static function(array &$d)use($id){
   radio_actor($d,true);$email=$d['users'][$id]['email'];
   foreach(['invites','pending'] as $n)foreach($d[$n] as $k=>$r)
    if(($r['used']??null)===$id||($r['email']??null)===$email)unset($d[$n][$k]);
   sn_clear_user($d,$id);unset($d['users'][$id]);return ['ok'=>true];
  });
 }finally{fclose($lock);}
}
function sn_change_mail(array $f,array $u):array{
 $email=radio_email($f['email']??'');$code=(string)random_int(100000,999999);
 $mail=radio_accounts_edit(static function(array &$d)use($email,$code,$u){
  $who=radio_actor($d);
  if(!radio_request_limit($d,'change-mail',$who['id'],4,3600))return new RadioAccountError('Espera antes de solicitar otro código.',429);
  if(!radio_mail_ready($d['mail'])||radio_find_email($d,$email))sn_fail('Correo no disponible. Contacta con el responsable.');
  $d['mail_changes'][$who['id']]=['email'=>$email,'expires'=>time()+600,'version'=>$who['version'],'hash'=>password_hash($code,PASSWORD_DEFAULT)];
  return $d['mail'];
 });
 radio_send_mail($mail,$email,'Confirma tu nuevo correo en Sintonauta',"Código de verificación para cambiar el correo de tu cuenta: ".$code.". Caduca en diez minutos. Si no lo has pedido, ignóralo.");
 return ['message'=>'Introduce el código enviado a tu nuevo correo. Caduca en diez minutos.'];
}
function sn_action(string $a,array $f):array{
 $d=radio_accounts();$u=radio_actor($d,in_array($a,['sn_site','sn_rules','sn_remove'],true));$id=$u['id'];
 if($a!=='sn_accept')sn_reauth($f);
 if($a==='sn_remove')return sn_remove($f);
 if($a==='sn_mail')return sn_change_mail($f,$u);
 if(in_array($a,['sn_export','sn_history'],true)){
  require_once __DIR__.'/podcast-library.php';
  $lib=radio_podcast_library($id,static function(array &$state)use($a){
   if($a==='sn_history')$state['news']=[];
   return $state;
  });
  if($a==='sn_export'){
   $fields=['id','name','email','role','created','active','dial','podcasts','podcast_index','pi_preferences','external_art','listening_point','navigation','ivoox_choice','consent_log','terms','terms_history','deletion_requested','history_cleared','podcast_folders','podcast_folder_members','episode_states'];
   $sessions=sn_sessions($d,$u);
   foreach($sessions as &$row)unset($row['id']);
   foreach($lib['news']??[] as $k=>$news)unset($lib['news'][$k]['token']);
   $out=['fecha'=>gmdate('c'),'cuenta'=>array_intersect_key($u,array_flip($fields)),'coleccion'=>$lib,'sesiones'=>$sessions];
   if(isset($u['home'])){
    $out['cuenta']['home']=sn_home_data($u);unset($out['cuenta']['home']['epoch']);
    $out['cuenta']['estadisticas']=array_intersect_key(sn_stats_report($u),array_flip(['retention','retentionChanged','archive','hours']));
   }
   foreach($u['subscription_start']??[] as $name=>$r)$out['altas_de_podcast'][$name]=$r['at']??null;
   if(isset($d['mail_changes'][$id]))$out['cambio_pendiente']=$d['mail_changes'][$id]['email'];
   foreach($d['invites'] as $r)if($r['used']===$id||($r['email']??'')===$u['email'])$out['invitaciones'][]=array_intersect_key($r,array_flip(['mode','created','expires','revoked']));
   if(is_null($out['cuenta']['dial']??null))$out['cuenta']['dial']=radio_dial(require dirname(__DIR__).'/stations.php');
   $out['cuenta']['podcasts']??=RADIO_DEFAULT_PODCASTS;
   return ['export'=>$out];
  }
 }
 $res=radio_accounts_edit(static function(array &$d)use($a,$id,$f){
  radio_actor($d,in_array($a,['sn_site','sn_rules'],true));$u=&$d['users'][$id];
  switch($a){
   case 'sn_site':return sn_site($d,$f);
   case 'sn_rules':
    if(!is_string($f['rules']??null)||(string)sn_policy($d)['changed']!==($f['revision']??null))sn_fail('Recarga antes de guardar las reglas.',409);
    $d['content_policy']=['rules'=>sn_rules($f['rules']),'changed'=>(int)(microtime(true)*1000)];break;
   case 'sn_accept':sn_terms($f);sn_accept($u);break;
   case 'sn_name':$u['name']=radio_name($f['name']??'');break;
   case 'sn_verify':
    $r=$d['mail_changes'][$id]??[];
    if(!$r||$r['version']!==$u['version']||radio_find_email($d,$r['email'])||!password_verify(sn_text($f,'code',6),$r['hash']))sn_fail('Código no válido o caducado.');
    foreach($d['invites'] as &$invite)if(($invite['used']??null)===$id)$invite['email']=null;
    unset($invite);$u['email']=$r['email'];sn_clear_user($d,$id);break;
   case 'sn_local':break;
   case 'sn_history':sn_home_clear($u);sn_pt_clear($u);unset($u['listening_point']);$u['history_cleared']=(int)(microtime(true)*1000);break;
   case 'sn_revoke':
    $k=sn_text($f,'sid',65);
    foreach(sn_sessions($d,$u) as $s)if($s['id']===$k&&!$s['actual']){
     if(isset($d['sessions'][$k])){unset($d['devices'][$d['sessions'][$k]['device']],$d['sessions'][$k]);}
     else foreach($d['devices']??[] as $key=>$v)if($v['uid']===$id&&$k==='r'.hash('sha256','device-'.$key))unset($d['devices'][$key]);
     return ['ok'=>true];
    }
    sn_fail('La sesión ya no está disponible.',409);
   case 'sn_logout':sn_clear_user($d,$id);break;
   case 'sn_delete':
    if($u['role']==='admin')sn_fail('Para cerrar la instalación sigue el procedimiento de administración.');
    $u['deletion_requested']??=time();break;
   case 'sn_cancel':unset($u['deletion_requested']);break;
   default:sn_fail('Acción desconocida.',404);
  }
  return ['ok'=>true];
 });
 if(in_array($a,['sn_logout','sn_verify'],true)){
  radio_device_forget();if(isset($_SESSION['seat']))radio_presence($_SESSION['seat'],null);
  $_SESSION=[];session_regenerate_id(true);$res['exit']=true;
 }
 return $res;
}
function sn_maintenance(array $d):void{
 $start=$d['privacy_start']??null;if(!$start||($d['last_cleanup']??0)>time()-86400)return;
 radio_accounts_edit(static function(array &$data){$data['last_cleanup']=time();foreach($data['users'] as &$u){sn_home_prune($u);sn_pt_prune($u);}unset($u);});
 $age=time()-86400*sn_days($d,'cache',7);
 foreach(['podcasts','mrr-v094','es'] as $folder){
  $dir=sys_get_temp_dir().'/radioapp-'.$folder.'-'.substr(hash('sha256',__DIR__),0,20);
  if(!is_dir($dir)||is_link($dir))continue;
  foreach(new DirectoryIterator($dir) as $p)if(!$p->isLink()&&$p->isFile()&&$p->getExtension()==='json'&&$p->getMTime()>$start&&$p->getMTime()<$age)@unlink($p->getPathname());
 }
}
function sn_filter(array $pack,array $s):array{
 if(isset($pack['episodes']))$pack['episodes']=array_values(array_filter($pack['episodes'],static fn($e)=>!sn_banned($s,$e)&&(!rp_ivoox_host($e['url']??'')||($GLOBALS['rpChoice']??'')==='allow')));
 return $pack;
}


function sn_saved(array $e):array{
 $show=$e['show']??[];
 if(sn_banned($show,$e)||sn_is('solo-web',$show['id']??'')){
  foreach(['url','image','web','photo','description','sourceAudioUrl','sourceAudioTarget'] as $k)$e[$k]='';
  $e['restricted']=true;
  foreach(['logo','web','feed','description'] as $k)$e['show'][$k]='';
 }
 return $e;
}

function sn_art_files():array{
 return [
  'radio-los40'=>['assets/logos/los40.svg','9573e09968891fc2164df805a5366ba2399d14127894e7ad323a736614c09419'],
  'radio-marca'=>['assets/logos/marca.png','7639b980055b4afbb07f8d059d4bbbf63db176aaee870d24252f47d0192f8071'],
  'radio-onda'=>['assets/logos/onda.png','9483f71f456252439ca69e4af6e8328db686781c4d1be14baad9d11da56e63c3'],
  'radio-rne1'=>['assets/logos/rne1.png','565d9980f8ca4b674849141817d07d9468bab8ed5c05c3fa0e21f5e8e8a68884'],
  'radio-rne3'=>['assets/logos/rne3.png','9d66c3308fbd21b755a7a22867a9bf0bbf12f6792feaa96801fdad3ce1a49a82'],
  'radio-kiss'=>['assets/logos/kiss.png','ee77270d845462e34a3fbe5951a29458d41af9120d60e44e8d544f1196b8bae5'],
  'radio-classic'=>['assets/logos/classic.svg','ce45625c070ac95e4f2e7a84edfaf616c4a03dde18b85965887dce6057c2678d'],
  'radio-cope'=>['assets/logos/cope.png','c6a8817dd3e3d17d5a6ce82ac6ef9caa2d399786dcff46aa66eb16cbaec22645'],
  'radio-rne5'=>['assets/logos/rne5.png','c0c802560f4727730d4ecce80e41172ed27880c1cdfabcedc5292c52b8a36a5a'],
  'radio-ser'=>['assets/logos/ser.png','2d95c3c14461df0aa5426084a2cccffbd41db02cedb96e0ac1ea4804b1d32289'],
  'radio-rock'=>['assets/logos/rock.png','79be6b5cc41fcd3f3608e39eacd59f09f02c4ad14073c610b4927f534f41d49c'],
  'pod-el-sotano'=>['assets/logos/rne3.png','9d66c3308fbd21b755a7a22867a9bf0bbf12f6792feaa96801fdad3ce1a49a82'],
  'pod-pedal-vintage'=>['assets/podcasts/pedal-vintage.jpg','a0854b26f429a79ae4a4364af48e3f91a71356c47dc8eada74c2af307faa6cec'],
  'pod-milenio-3'=>['assets/podcasts/milenio-3.jpg','f9a270e1dd94b02d3cf2fd3111553bd6364d53d50747c5ae1d6914f10c0b8ec7'],
  'pod-mrr-radio'=>['assets/podcasts/mrr-radio.jpg','2e17a2a45c281cb5788e09abbebdbc2758d99712567ba260942876dabf7ce3b2'],
 ];
}
