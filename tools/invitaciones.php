<?php
declare(strict_types=1);
// Auditoría por defecto. El instalador no programa ni ejecuta esta limpieza.
if (PHP_SAPI !== 'cli') {http_response_code(404); exit;}
function revisar(array $args): void {
    if (!in_array(count($args),[2,4],true) || (isset($args[2]) && $args[2]!=='--aplicar')) {
        throw new RuntimeException('Uso · php tools/invitaciones.php RUTA_APP [--aplicar DIRECTORIO_PRIVADO]');
    }
    $app=realpath($args[1]);
    if (!$app || !is_file($app.'/index.php') || !is_file($app.'/includes/privacidad.php')) throw new RuntimeException('Revisa la ruta de Sintonauta.');
    require_once $app.'/includes/directory.php';
    require_once $app.'/includes/accounts.php';
    $file=RADIO_ACCOUNTS_FILE;
    $apply=isset($args[2]);
    $lock=dirname($file).'/cuentas.lock';
    if (is_link($file)||is_link($lock)||!is_file($file)) throw new RuntimeException('Falta el almacén o hay enlaces.');
    $handle=null;
    if ($apply) {
        $dest=realpath($args[3]);
        $web=dirname($app);
        if (!$dest || !is_dir($dest) || !is_writable($dest) || (fileperms($dest)&0077)!==0 ||
            $dest===$web || str_starts_with($dest,$web.'/') || $dest===dirname($file)) {
            throw new RuntimeException('Usa un directorio de copias privado, con modo 700 y fuera de la raíz web.');
        }
        $handle=@fopen($lock,'c');
        if (!$handle || !flock($handle, LOCK_EX)) throw new RuntimeException('Sin bloqueo exclusivo.');
    }
    try {
        $before=radio_accounts();
        $protected=[];
        foreach ($before['pending'] as $entry) {
            if (!is_string($entry['invite']??null)) throw new RuntimeException('Registro de alta pendiente desconocido.');
            $protected[$entry['invite']]=true;
        }
        $now=time(); $cutoff=$now-90*86400; $expired=0; $old=[];
        foreach ($before['invites'] as $key=>$row) {
            $expires=$row['expires']??null;
            if (!is_int($expires)||$expires<=0||$expires>$now) continue;
            $expired++;
            if ($expires<$cutoff && !isset($protected[$key]) && is_string($key)
                && preg_match('/^[a-f0-9]{64}$/D',$key) && is_int($row['created']??null)
                && $row['created']>0 && $row['created']<$expires) $old[]=$key;
        }
        echo 'Invitaciones · '.count($before['invites']).' en total · '.$expired.' caducadas · '.count($old)." con más de 90 días desde la caducidad y aptas para limpieza.\n";
        if (!$apply || !$old) {echo "Sin cambios.\n";return;}
        $raw=file_get_contents($file);
        if (!is_string($raw) || !str_starts_with($raw,RADIO_PRIVATE_PREFIX)) throw new RuntimeException('Formato incorrecto.');
        $data=json_decode(substr($raw,strlen(RADIO_PRIVATE_PREFIX)),false,512,JSON_THROW_ON_ERROR);
        if (!is_object($data->invites)) throw new RuntimeException('Revisa las invitaciones.');
        $planned=$before;
        foreach ($old as $key) { unset($data->invites->{$key},$planned['invites'][$key]); }
        $new=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
        if (json_decode($new,true,512,JSON_THROW_ON_ERROR)!==$planned) throw new RuntimeException('La comparación de datos ha fallado.');
        $backup=$dest.'/antes-invitaciones-'.bin2hex(random_bytes(12)).'.php';
        $fp=@fopen($backup,'xb');
        if (!$fp) throw new RuntimeException('No se pudo crear la copia.');
        try { if (fwrite($fp,$raw)!==strlen($raw) || !fflush($fp) || !fsync($fp)) throw new RuntimeException('Copia incompleta.'); }
        finally { fclose($fp); }
        if (file_get_contents($backup)!==$raw || file_get_contents($file)!==$raw) throw new RuntimeException('Copia sin verificar o datos cambiados.');
        echo "Copia privada verificada · $backup\n";
        if (!radio_write_file($file,RADIO_PRIVATE_PREFIX.$new)) throw new RuntimeException('No se pudo guardar.');
        if (radio_accounts()!==$planned) throw new RuntimeException('Verifica el resultado con la copia antes de reabrir el sitio.');
        echo 'Invitaciones retiradas · '.count($old).". Resto del almacén verificado.\n";
    } finally { if ($handle) fclose($handle); }
}
umask(0077);
try { revisar($argv); }
catch (Throwable $e) { fwrite(STDERR,($e instanceof RuntimeException?$e->getMessage():'Revisa los archivos y permisos.')."\n"); exit(1); }
