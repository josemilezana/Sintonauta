<?php
declare(strict_types=1);
// Only serve a known, pre-existing local asset, never a remote URL or arbitrary path.
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);exit;}
if(array_keys($_GET)!==['id']||!is_string($_GET['id'])){http_response_code(404);exit;}
require __DIR__.'/includes/auth.php';
if(!$access){http_response_code(401);exit;}
session_write_close();
$id=$_GET['id'];
$known=sn_art_files();
$entry=$known[$id]??null;
if(!$entry){http_response_code(404);exit;}
[$relative,$digest]=$entry;
$path=__DIR__.'/'.$relative;
if(str_starts_with($id,'radio-')){
 $stations=array_column(require __DIR__.'/stations.php',null,'id');
 $s=$stations[substr($id,6)]??null;
 $ok=$s&&$s['logo']===$relative&&sn_station($s)['logo']==='caratula.php?id='.$id;
}else{
 $shows=json_decode(file_get_contents(__DIR__.'/includes/podcast-fijos.json'),true);
 $show=$shows[substr($id,4)]??null;
 $ok=$show&&($show['logo']??'')===$relative&&!sn_banned($show)&&!sn_is('solo-web',$show['id'])&&!rp_ivoox_blocked($show);
}
if(!$ok||sn_is('imagen',$relative,$id)||realpath($path)!==$path||!is_file($path)||filesize($path)>3000000){http_response_code(404);exit;}
$body=file_get_contents($path);
if($body===false||!hash_equals($digest,hash('sha256',$body))){http_response_code(404);exit;}
header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
header('Cross-Origin-Resource-Policy: same-origin');
header('Cache-Control: private, no-store');
header('Content-Type: '.match(pathinfo($path,PATHINFO_EXTENSION)){'png'=>'image/png','jpg'=>'image/jpeg','svg'=>'image/svg+xml'});
if($_SERVER['REQUEST_METHOD']==='GET')echo $body;

