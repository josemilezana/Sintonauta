<?php
declare(strict_types=1);

// A release is advertised only when both the APK and its corresponding source
// archive match the operator's private, previously verified release metadata.
function sn_android_release(?string $dir=null): ?array
{
    $dir ??= __DIR__.'/android';
    $meta=$dir.'/info.json';
    if (!is_dir($dir) || is_link($dir) || !is_file($meta) || is_link($meta) || filesize($meta)>16384) return null;
    $info=json_decode((string)@file_get_contents($meta),true);
    if (!is_array($info)) return null;
    $version=$info['version']??null;
    if (!is_string($version) || !preg_match('/^[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}$/D',$version)) return null;
    $code=$info['version_code']??$info['versionCode']??($version==='1.0.1'?5:null);
    if (!is_int($code) || $code<5 || $code>2147483647 || ($version==='1.0.1' && $code!==5) || ($version!=='1.0.1' && $code<=5)) return null;
    $files=['apk'=>$dir.'/Sintonauta.apk','source'=>$dir.'/fuentes.zip'];
    foreach (['apk'=>'sha256','source'=>'source_sha256'] as $kind=>$key) {
        $expected=$info[$key]??null;$file=$files[$kind];
        if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected) || !is_file($file) || is_link($file)) return null;
        $actual=@hash_file('sha256',$file);
        if (!is_string($actual) || !hash_equals($expected,$actual)) return null;
    }
    return ['version'=>$version,'code'=>$code,'files'=>$files];
}
