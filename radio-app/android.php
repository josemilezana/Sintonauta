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
$dir=__DIR__.'/includes/android';
$meta=$dir.'/info.json';
$info=is_file($meta) && !is_link($meta) ? json_decode((string)file_get_contents($meta),true) : null;
$file=$dir.($src?'/fuentes.zip':'/Sintonauta.apk');
if ((!$src&&($info['version']??'')!=='1.0.1') || !is_array($info) || !preg_match('/^[a-zA-Z0-9.-]{1,48}$/D',$info['version']??'')
    || is_link($dir) || !is_file($file) || is_link($file)
    || !hash_equals((string)($info[$src?'source_sha256':'sha256']??''),(string)hash_file('sha256',$file))) {
    http_response_code(404); exit;
}
$name='Sintonauta-'.$info['version'].($src?'-fuentes.zip':'.apk');
header('Content-Type: '.($src?'application/zip':'application/vnd.android.package-archive'));
header('Content-Disposition: attachment; filename="'.$name.'"');
header('Content-Length: '.filesize($file));
if ($_SERVER['REQUEST_METHOD']==='GET') readfile($file);
