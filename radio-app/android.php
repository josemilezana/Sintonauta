<?php
declare(strict_types=1);
// Authenticate before serving a binary. Separate source download for users.
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
if (!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','HEAD'],true)) {
    header('Allow: GET, HEAD'); http_response_code(405); exit;
}
$src=($_GET['fuentes']??'')==='1';
{
 if(array_diff(array_keys($_GET),['fuentes'])){http_response_code(400);exit;}
 require __DIR__.'/includes/auth.php';
 if(!$access){http_response_code(401);exit('Inicia sesión para descargar Android.');}
 session_write_close();
}
require_once __DIR__.'/includes/android-release.php';
$release=sn_android_release();
if (!$release) {http_response_code(404);exit;}
$file=$release['files'][$src?'source':'apk'];
$name='Sintonauta-'.$release['version'].($src?'-fuentes.zip':'.apk');
header('Content-Type: '.($src?'application/zip':'application/vnd.android.package-archive'));
header('Content-Disposition: attachment; filename="'.$name.'"');
header('Content-Length: '.filesize($file));
if ($_SERVER['REQUEST_METHOD']==='GET') readfile($file);
