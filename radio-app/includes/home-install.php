<?php
// The binary and matching source remain protected by android.php.
require_once __DIR__.'/android-release.php';
$snApkInfo=sn_android_release();
$snApkAvailable=$snApkInfo!==null;
