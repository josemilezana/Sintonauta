<?php
declare(strict_types=1);
// Comprobación local de estructuras, sin exponer nombres, credenciales ni contenidos.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$root = dirname(__DIR__).'/radio-app';
$mode = $argv[1] ?? 'verificar';
if (!in_array($mode, ['iniciar','verificar','migrar','administrador'], true)) {
    fwrite(STDERR,"Uso: php tools/almacen.php iniciar|verificar|migrar|administrador\n");
    exit(2);
}
function read_store(string $path): array
{
    if (is_link($path)) throw new RuntimeException('Hay un almacén enlazado.');
    $raw = file_get_contents($path);
    if ($raw === false || !str_starts_with($raw, RADIO_PRIVATE_PREFIX)) {
        throw new RuntimeException('Un almacén tiene un formato desconocido.');
    }
    $data = json_decode(substr($raw, strlen(RADIO_PRIVATE_PREFIX)), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Estructura privada no válida.');
    return $data;
}
try {
    if (PHP_VERSION_ID < 80300) throw new RuntimeException('Se requiere PHP 8.3 o posterior.');
    foreach (['session','json','ctype','filter','hash','curl','openssl','dom','SimpleXML','pdo_sqlite'] as $name) {
        if (!extension_loaded($name)) throw new RuntimeException('Falta la extensión PHP '.$name);
    }
    foreach (['Exception.php','PHPMailer.php','SMTP.php'] as $class) {
        require_once $root.'/includes/vendor/phpmailer/src/'.$class;
    }
    if (\PHPMailer\PHPMailer\PHPMailer::VERSION !== '7.5.0' || \PHPMailer\PHPMailer\SMTP::VERSION !== '7.5.0') {
        throw new RuntimeException('Biblioteca de correo no reconocida.');
    }
    $probe = new PDO('sqlite::memory:');
    $probe->exec("CREATE VIRTUAL TABLE words USING fts5(title, tokenize='unicode61 remove_diacritics 2', prefix='1 2')");
    $probe->exec("INSERT INTO words VALUES ('Música')");
    if (!$probe->query("SELECT count(*) FROM words WHERE words MATCH 'musica'")->fetchColumn()) {
        throw new RuntimeException('FTS5 no responde.');
    }
    require_once $root.'/includes/runtime.php';
    $settings = radio_configuration();
    // El kit se extrae en una carpeta temporal. Respeta las rutas reales de MAMP.
    $existing = getenv('RADIOAPP_CHECK_MAMP');
    if ($mode==='migrar' && $existing) {
        $app = $existing.'/htdocs/radio-app';
        if (is_dir($app.'/datos-radio')) {
            $default = $app.'/datos-radio';
            $settings['data_dir'] ??= $default;
            if (realpath($settings['data_dir']) !== realpath($default) &&
                (is_file($default.'/usuarios.php') || is_file($default.'/emisoras.php') || glob($default.'/podcasts-*.php'))) {
                throw new RuntimeException('Hay datos locales previos. Revisa la ruta antes de continuar.');
            }
        }
        $settings['podcast_index_db'] ??= $existing.'/radioapp-datos/podcastindex.sqlite';
    }
    $directory = $settings['data_dir'] ?? $root.'/datos-radio';
    if ($mode==='iniciar' && is_string($directory) && str_starts_with($directory,'/') && !file_exists($directory)) {
        if (!mkdir($directory,0700,true)) throw new RuntimeException('No se pudo crear el directorio privado.');
        if ($directory===$root.'/datos-radio') file_put_contents($directory.'/.htaccess',"Require all denied\n", LOCK_EX);
    }
    $directory = radio_data_directory($settings);
    if (!is_writable($directory)) throw new RuntimeException('PHP necesita escribir en el directorio privado.');
    if ($directory===realpath($root.'/datos-radio')
        && trim((string)@file_get_contents($directory.'/.htaccess'))!=='Require all denied') {
        throw new RuntimeException('Comprueba la protección de datos-radio.');
    }
    if (!is_writable(sys_get_temp_dir())) throw new RuntimeException('Directorio temporal de PHP sin acceso.');
    $config = radio_bootstrap($settings);
    require_once $root.'/includes/directory.php';
    require_once $root.'/includes/accounts.php';
    require_once $root.'/includes/proteccion.php';
    require_once $root.'/includes/dial.php';
    require_once $root.'/includes/podcasts.php';
    $builtins = require $root.'/stations.php';
    if (is_link(RADIO_ACCOUNTS_FILE) || is_link(RADIO_SAVED_FILE)) throw new RuntimeException('Revisa los enlaces en los datos privados.');
    $accounts = radio_accounts();
    radio_legacy_dial($builtins);
    $catalog = podcast_catalog();
    foreach ($accounts['users'] as $user) {
        radio_decode_dial($user['dial'] ?? null, $builtins);
        foreach ($user['podcasts'] ?? [] as $id) {
            if (!isset($catalog[$id]) && preg_match('/^(ivoox|rtve)-[0-9]+$/D',$id)) {
                throw new RuntimeException('La cuenta usa el directorio heredado. Configura RADIOAPP_LEGACY_PODCASTS.');
            }
        }
    }
    $collections = glob($directory.'/podcasts-*.php');
    if ($collections===false) throw new RuntimeException('No se pueden enumerar las colecciones.');
    foreach ($collections as $path) {
        $state = read_store($path);
        if (!is_array($state['lists'] ?? null) || !is_array($state['news'] ?? null))
            throw new RuntimeException('Colección de podcasts incompatible.');
    }
    if (file_exists($directory.'/presencia.php')) {
        $state=read_store($directory.'/presencia.php');
        if (!is_int($state['limit'] ?? null) || !is_array($state['sessions'] ?? null))
            throw new RuntimeException('Almacén de presencia incompatible.');
    }
    $db=podcast_snapshot_db();
    if ($db) {
        $v=(int)$db->query('PRAGMA user_version')->fetchColumn();
        $info=$db->query('SELECT name,value FROM info')->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($v===2) {
            if (empty($info['build_id']) || !podcast_snapshot_can_search_index($db))
                throw new RuntimeException('Revisa la edición v2 y el módulo FTS5.');
            $db->query('SELECT f.id FROM facets f JOIN catmap m ON m.id=f.id JOIN categories c ON c.id=m.cat LIMIT 1');
        }
        echo "Catálogo v$v reconocido en modo de lectura.\n";
    } else {
        echo "Podcast Index pendiente de importar. El resto de la aplicación puede iniciarse.\n";
    }
    if (!empty($config['app_public_url'])) radio_public_base($config);
    if ($mode==='administrador') {
        if ($accounts['users'] || !empty($config['password_hash'])) throw new RuntimeException('La instalación ya tiene cuenta o credencial de migración.');
        if (function_exists('stream_isatty') && stream_isatty(STDIN)) throw new RuntimeException('Ejecuta tools/admin.py para introducir la contraseña de forma oculta.');
        $fields=json_decode((string)fgets(STDIN,8192),true,32,JSON_THROW_ON_ERROR);
        if (($fields['terms']??false)!==true) throw new RuntimeException('Review and accept the terms before creating your account.');
        radio_initialize($fields,$config,true,$builtins);
        echo "Cuenta administradora creada.\n";
    } else {
        echo "PHP ".PHP_VERSION." y FTS5 disponibles. Cuentas v1, dial y colecciones compatibles. ";
        echo count($accounts['users'])." cuentas y ".count($collections)." colecciones independientes.\n";
        if ($mode==='migrar') echo "Actualización a v1.0.4 sin cambios de esquema. Cero escrituras sobre los almacenes.\n";
    }
} catch (Throwable $error) {
    $message = $error instanceof RuntimeException ? $error->getMessage() : 'Revisa el formato de los datos o la configuración.';
    fwrite(STDERR, "Comprobación detenida. ".$message."\n");
    exit(1);
}
