<?php
// The binary and matching source remain protected by android.php.
$snApkDir=__DIR__.'/android';
$snApkInfo=is_file($snApkDir.'/info.json')&&!is_link($snApkDir.'/info.json')?json_decode((string)@file_get_contents($snApkDir.'/info.json'),true):null;
$snApkAvailable=is_array($snApkInfo)&&($snApkInfo['version']??'')==='1.0.1'&&!is_link($snApkDir)&&is_file($snApkDir.'/Sintonauta.apk')&&!is_link($snApkDir.'/Sintonauta.apk');
