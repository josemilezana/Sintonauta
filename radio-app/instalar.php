<?php header('Referrer-Policy: no-referrer'); ?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Instalar Sintonauta</title>
<meta name="theme-color" content="#192e2a">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" type="image/svg+xml" href="assets/icon.svg?v=1.0.4">
<link rel="apple-touch-icon" href="assets/icon-192.png?v=1.0.4">
<link rel="stylesheet" href="assets/instalar.css?v=1.0.4"></head>
<body class="install-page"><main><a href="./">← Volver a Sintonauta</a>
<p>Lee los pasos de tu navegador y vuelve al acceso antes de añadir el icono. Así se abrirá la radio al tocarlo.</p>
<?php require __DIR__.'/includes/guia-instalacion.php'; ?>
</main></body></html>
