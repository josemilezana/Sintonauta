<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','HEAD'],true)) {
    header('Allow: GET, HEAD'); http_response_code(405); exit;
}
if (!$_GET) {
    // Native clients open this link in the external browser. The browser
    // authenticates separately; no cookies, credentials or tokens are passed.
    header('Location: ./?apk_actualizar=1',true,302);exit;
}
if (count($_GET)!==1 || ($_GET['info']??null)!=='1') {http_response_code(400);exit;}
require __DIR__.'/includes/android-release.php';
$release=sn_android_release();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD']==='GET') echo json_encode($release?['available'=>true,'version'=>$release['version'],'code'=>$release['code']]:['available'=>false],JSON_THROW_ON_ERROR);
