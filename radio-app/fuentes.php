<?php
declare(strict_types=1);
// Fixed corresponding-source artifact; no parameters, no arbitrary file access.
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','HEAD'], true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
if($_GET){http_response_code(400);exit;}
require __DIR__.'/includes/auth.php';
if(!$access){http_response_code(401);exit('Inicia sesión para descargar el código.');}
session_write_close();
$file = __DIR__.'/includes/sintonauta-source.zip';
if (!is_file($file) || is_link($file)) { http_response_code(503); exit; }
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="Sintonauta-fuentes-v1.2.0-dev6.zip"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Content-Length: '.filesize($file));
if ($method === 'GET') readfile($file);
