<?php
declare(strict_types=1);

// Local bootstrap requires a loopback connection and a matching host.
function radio_local_request(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)
        && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::\d{1,5})?$/iD', $_SERVER['HTTP_HOST'] ?? '') === 1;
}

function radio_configuration(): array
{
    $root = dirname(__DIR__);
    $external = getenv('RADIOAPP_CONFIG');
    $file = $external ?: $root.'/config.php';
    $settings = [];
    if ($external || file_exists($file) || is_link($file)) {
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Falta el archivo de configuración o no se puede leer.');
        }
        $settings = require $file;
        if (!is_array($settings)) throw new RuntimeException('La configuración debe devolver un array.');
    }
    foreach (['RADIOAPP_DATA_DIR'=>'data_dir', 'RADIOAPP_PUBLIC_URL'=>'app_public_url'] as $name=>$key) {
        $value = getenv($name);
        if ($value !== false && $value !== '') $settings[$key] = $value;
    }
    return $settings;
}

function radio_data_directory(array $settings): string
{
    $legacy = dirname(__DIR__).'/datos-radio';
    $path = $settings['data_dir'] ?? $legacy;
    if (!is_string($path) || !str_starts_with($path,'/') || !is_dir($path)
        || !is_readable($path) || !is_executable($path)) {
        throw new RuntimeException('Revisa la ruta y los permisos del directorio de datos.');
    }
    $dir = realpath($path);
    if (!$dir || $dir==='/') throw new RuntimeException('Directorio de datos no válido.');
    if ($dir !== realpath($legacy)) {
        if (is_file($legacy.'/usuarios.php') || is_file($legacy.'/emisoras.php') || glob($legacy.'/podcasts-*.php')) {
            throw new RuntimeException('Hay datos en el directorio anterior. Revisa la configuración antes de cambiarlo.');
        }
        foreach ([dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
            if ($root === '' || !($public = realpath($root))) continue;
            if ($dir === $public || str_starts_with($dir, $public.'/')) {
                throw new RuntimeException('El directorio externo de datos debe estar fuera de la raíz web.');
            }
        }
    }
    return $dir;
}

// Resolve both stores together, including from CLI diagnostics.
function radio_bootstrap(?array $settings = null): array
{
    $settings ??= radio_configuration();
    $directory = radio_data_directory($settings);
    define('RADIO_ACCOUNTS_FILE', $directory.'/usuarios.php');
    define('RADIO_SAVED_FILE', $directory.'/emisoras.php');
    return $settings;
}
