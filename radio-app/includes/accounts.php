<?php
declare(strict_types=1);

require_once __DIR__.'/runtime.php';
require_once __DIR__.'/home.php';
require_once __DIR__.'/podcast-tools.php';
if (!defined('RADIO_ACCOUNTS_FILE')) $config = radio_bootstrap();
define('RADIO_DEFAULT_PODCASTS',array_values(array_intersect(['pedal-vintage','milenio-3','mrr-radio'],array_keys(json_decode(file_get_contents(__DIR__.'/podcast-fijos.json'),true)?:[]))));
const RADIO_NAV_SECTIONS = ['home','radio','podcasts','tv','account'];
const RADIO_PRIVATE_PREFIX = "<?php exit; ?>\n";

final class RadioAccountError extends RuntimeException {}

function radio_accounts(): array
{
    if (!is_file(RADIO_ACCOUNTS_FILE)) {
        return ['schema'=>1, 'users'=>[], 'invites'=>[], 'pending'=>[], 'resets'=>[], 'limits'=>[], 'mail'=>[]];
    }
    $raw = @file_get_contents(RADIO_ACCOUNTS_FILE);
    if (!is_string($raw) || !str_starts_with($raw, RADIO_PRIVATE_PREFIX)) throw new RadioAccountError('No se pudieron leer las cuentas. Revisa datos-radio.', 503);
    $data = json_decode(substr($raw, strlen(RADIO_PRIVATE_PREFIX)), true);
    if (!is_array($data) || ($data['schema'] ?? null) !== 1) throw new RadioAccountError('El archivo de cuentas requiere revisión.', 503);
    foreach (['users','invites','pending','resets','limits','mail'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key])) throw new RadioAccountError('El archivo de cuentas está incompleto.', 503);
    }
    return $data;
}

function radio_device_valid(array $data,?array $entry): bool
{
    if (!$entry || ($entry['expires'] ?? 0)<=time()) return false;
    $u=$data['users'][$entry['uid'] ?? ''] ?? null;
    return $u && $u['active'] && $u['version']===($entry['version'] ?? null);
}

function radio_accounts_edit(callable $update): mixed
{
    $lock = @fopen(dirname(RADIO_ACCOUNTS_FILE).'/cuentas.lock', 'c');
    if (!$lock) throw new RadioAccountError('Sintonauta necesita permiso de escritura en datos-radio.', 503);
    try {
        if (!flock($lock, LOCK_EX)) throw new RadioAccountError('No se pudo guardar la cuenta. Vuelve a intentarlo.', 503);
        $data = radio_accounts();
        $previous = $data;
        foreach (['pending','resets','limits'] as $key) {
            foreach ($data[$key] as $id=>$row) if (($row['expires'] ?? 0) < time()) unset($data[$key][$id]);
        }
        if(function_exists('sn_clean'))sn_clean($data);
        $result = $update($data);
        foreach ($data['devices'] ?? [] as $key=>$entry) {
            if (!radio_device_valid($data,$entry)) unset($data['devices'][$key]);
        }
        if ($data !== $previous) {
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (!radio_write_file(RADIO_ACCOUNTS_FILE, RADIO_PRIVATE_PREFIX.$json)) throw new RadioAccountError('No se guardó el cambio. Revisa espacio y permisos de datos-radio.', 503);
        }
        // Failed authentication can still commit its attempt counter.
        if ($result instanceof RadioAccountError) throw $result;
        return $result;
    } finally {
        fclose($lock);
    }
}

function radio_actor(array $data, bool $admin = false): array
{
    $id = $_SESSION['user_id'] ?? '';
    $user = is_string($id) ? ($data['users'][$id] ?? null) : null;
    $device=$_SESSION['device_hash'] ?? null;
    $entry=$device!==null ? ($data['devices'][$device] ?? null) : null;
    if ((function_exists('sn_check_session')&&!sn_check_session($data)) || ($device!==null && (!radio_device_valid($data,$entry) || $entry['uid']!==$id))
        || !$user || !$user['active'] || $user['version'] !== ($_SESSION['user_version'] ?? null)
        || time() - (int)($_SESSION['last'] ?? 0) > 43200 || time() - (int)($_SESSION['started'] ?? 0) > 604800) {
        throw new RadioAccountError('Inicia sesión para continuar.', 401);
    }
    if ($admin && $user['role'] !== 'admin') throw new RadioAccountError('Esta acción corresponde a la cuenta administradora.', 403);
    return $user;
}

// Listening preferences have the lifetime of the account or of the current guest session.
function radio_listener(): array
{
    if (empty($GLOBALS['guest'])) return radio_actor(radio_accounts());
    return $_SESSION['listener'] ??= [
        'id'=>'guest-'.bin2hex(random_bytes(16)), 'name'=>'Invitado', 'role'=>'guest',
        'email'=>'', 'dial'=>null, 'podcasts'=>RADIO_DEFAULT_PODCASTS
    ];
}

function radio_guest_change(callable $change): mixed
{
    $id=$_SESSION['listener']['id'] ?? null;
    $reopen=session_status()!==PHP_SESSION_ACTIVE;
    if ($reopen && !session_start(['use_cookies'=>0,'cache_limiter'=>''])) throw new RadioAccountError('Vuelve a entrar como invitado.',401);
    try {
        if (!$id || empty($_SESSION['guest']) || ($_SESSION['listener']['id'] ?? null)!==$id
            || time()-($_SESSION['last'] ?? 0)>43200 || time()-($_SESSION['started'] ?? 0)>604800)
            throw new RadioAccountError('La sesión de invitado ha terminado.',401);
        return $change($_SESSION);
    } finally {if ($reopen) session_write_close();}
}

function radio_edit_listener(callable $change): mixed
{
    if (!empty($GLOBALS['guest'])) {
        return radio_guest_change(static function(array &$session) use ($change): mixed {
            $user=$session['listener'];
            $result=$change($user);
            $session['listener']=$user;
            return $result;
        });
    }
    return radio_accounts_edit(static function(array &$data) use ($change): mixed {
        $actor=radio_actor($data);
        return $change($data['users'][$actor['id']]);
    });
}

function radio_public_user(array $user): array
{
    return array_intersect_key($user, array_flip(['id','name','email','role','active','created','legacy_owner']));
}

function radio_save_navigation(array $fields): array
{
    $section = $fields['nav_section'] ?? null;
    $updated = filter_var($fields['nav_updated'] ?? null, FILTER_VALIDATE_INT);
    if (!in_array($section, RADIO_NAV_SECTIONS, true) || !$updated || $updated < 1
        || $updated > (int)(microtime(true) * 1000) + 300000) {
        throw new RadioAccountError('Pestaña no válida.', 400);
    }
    return radio_edit_listener(static function (array &$listener) use ($section, $updated): array {
        // Una petición retrasada no debe deshacer la visita más reciente.
        if ($updated > ($listener['navigation']['updated'] ?? 0)) {
            $listener['navigation'] = ['section'=>$section, 'updated'=>$updated];
        }
        return $listener['navigation'];
    });
}

function radio_start_session(array $user): void
{
    radio_seat($user);
    $seat = $_SESSION['seat'];
    session_regenerate_id(true);
    $_SESSION = ['seat'=>$seat, 'seat_seen'=>time(), 'csrf'=>bin2hex(random_bytes(32)), 'user_id'=>$user['id'], 'user_version'=>$user['version'], 'last'=>time(), 'started'=>time()];
}

function radio_email(mixed $value): string
{
    if (!is_string($value)) throw new RadioAccountError('Introduce un correo válido.', 400);
    $email = strtolower(trim($value));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RadioAccountError('Introduce un correo válido.', 400);
    return $email;
}

function radio_name(mixed $value): string
{
    if (!is_string($value)) throw new RadioAccountError('Introduce tu nombre.', 400);
    $name = radio_text($value, 80);
    if ($name === '') throw new RadioAccountError('Introduce tu nombre.', 400);
    return $name;
}

function radio_new_password(array $fields): string
{
    $password = $fields['password'] ?? '';
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new RadioAccountError('Usa una frase de al menos 12 caracteres, sin superar 72 bytes (los acentos ocupan más de uno).', 400);
    }
    if ($password !== ($fields['confirm'] ?? null)) throw new RadioAccountError('Las contraseñas no coinciden.', 400);
    return password_hash($password, PASSWORD_DEFAULT);
}

function radio_find_email(array $data, string $email): ?array
{
    foreach ($data['users'] as $u) if ($u['email'] === $email) return $u;
    return null;
}

function radio_limit(array &$data, string $key, int $maximum, int $seconds): bool
{
    $key = hash('sha256', $key);
    $row = $data['limits'][$key] ?? ['count'=>0, 'expires'=>time() + $seconds];
    if ($row['expires'] < time()) $row = ['count'=>0, 'expires'=>time() + $seconds];
    if ($row['count'] >= $maximum) return false;
    $row['count']++;
    $data['limits'][$key] = $row;
    return true;
}

function radio_request_limit(array &$data, string $purpose, string $subject, int $max = 10, int $seconds = 900): bool
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return radio_limit($data, $purpose.'-ip-'.$ip, $max * 4, $seconds)
        && radio_limit($data, $purpose.'-subject-'.$subject, $max, $seconds);
}

function radio_account_record(string $name, string $email, string $hash, string $role): array
{
    return ['id'=>bin2hex(random_bytes(16)), 'name'=>$name, 'email'=>$email, 'password_hash'=>$hash,
        'role'=>$role, 'active'=>true, 'version'=>1, 'created'=>time(), 'dial'=>null, 'legacy_owner'=>false];
}

function radio_initialize(array $fields, ?array $config, bool $local, array $builtins): array
{
    $email = radio_email($fields['email'] ?? '');
    $name = radio_name($fields['name'] ?? '');
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    if (empty($config['password_hash']) && !$local) throw new RadioAccountError('Crea la cuenta administradora desde el servidor local o configura el acceso inicial.', 403);
    $hash = $config['password_hash'] ?? null;
    if (!$hash) $hash = radio_new_password($fields);
    return radio_accounts_edit(static function (array &$data) use ($email,$name,$password,$hash,$config,$builtins): array|RadioAccountError {
        if ($data['users']) return new RadioAccountError('Ya existe la cuenta administradora. Inicia sesión.', 409);
        if (!radio_request_limit($data, 'initialize', 'owner')) return new RadioAccountError('Espera quince minutos antes de intentarlo de nuevo.', 429);
        if (!empty($config['password_hash']) && !password_verify($password, $config['password_hash'])) {
            return new RadioAccountError('La contraseña actual no es correcta.', 403);
        }
        $user = radio_account_record($name, $email, $hash, 'admin');
        try { $user['dial'] = radio_pack_dial(radio_legacy_dial($builtins), $builtins); }
        catch (RuntimeException $e) { throw new RadioAccountError($e->getMessage(),503); }
        $user['legacy_owner'] = true;
        sn_accept($user); $data['users'][$user['id']] = $user;
        foreach (['smtp_host','smtp_port','smtp_security','smtp_user','smtp_password','smtp_from','smtp_from_name'] as $key) {
            if (isset($config[$key])) $data['mail'][$key] = $config[$key];
        }
        return $user;
    });
}

function radio_login(array $fields): array
{
    $email = radio_email($fields['email'] ?? '');
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    if (strlen($password) > 512) $password = '';
    return radio_accounts_edit(static function (array &$data) use ($email,$password): array|RadioAccountError {
        if (!radio_request_limit($data, 'login', $email)) return new RadioAccountError('Demasiados intentos. Espera quince minutos.', 429);
        $u = radio_find_email($data, $email);
        // A fixed bcrypt hash gives unknown accounts the same password-verification work.
        $hash = $u['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $valid = password_verify($password, $hash);
        if (!$u || !$u['active'] || !$valid) return new RadioAccountError('Correo o contraseña incorrectos.', 403);
        unset($data['limits'][hash('sha256','login-subject-'.$email)]);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $u['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $data['users'][$u['id']] = $u;
        }
        return $u;
    });
}

function radio_invitation(array $data, string $token): array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new RadioAccountError('La invitación no es válida.', 410);
    $invite = $data['invites'][hash('sha256',$token)] ?? null;
    if (!$invite || $invite['expires'] <= time() || $invite['used'] || $invite['revoked']) {
        throw new RadioAccountError('La invitación ha caducado, se ha utilizado o se ha cancelado.', 410);
    }
    return $invite;
}

function radio_public_base(?array $config = null): string
{
    $local = radio_local_request();
    if ($local && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off')) {
        $port = (int)($_SERVER['SERVER_PORT'] ?? 80);
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (!preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/D', $host)) $host = 'localhost'.($port === 80 ? '' : ':'.$port);
        $path = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        return 'http://'.$host.$path.'/';
    }
    $url = trim((string)($config['app_public_url'] ?? ''));
    if (!radio_public_url($url, true) || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) {
        throw new RadioAccountError('Configura la URL HTTPS de la instalación en app_public_url.', 503);
    }
    return rtrim($url,'/').'/';
}

function radio_mail_ready(array $mail): bool
{
    return !empty($mail['smtp_host']) && !empty($mail['smtp_user']) && !empty($mail['smtp_password']) && !empty($mail['smtp_from']);
}

function radio_send_mail(array $settings, string $email, string $subject, string $body): void
{
    if (!radio_mail_ready($settings)) throw new RadioAccountError('Configura el envío de correo en Cuenta para poder verificar las altas.', 503);
    foreach (['Exception.php','PHPMailer.php','SMTP.php'] as $file) require_once __DIR__.'/vendor/phpmailer/src/'.$file;
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $settings['smtp_host'];
        $mail->Port = (int)($settings['smtp_port'] ?? 465);
        $mail->SMTPAuth = true;
        $mail->Username = $settings['smtp_user'];
        $mail->Password = $settings['smtp_password'];
        $mail->SMTPSecure = ($settings['smtp_security'] ?? 'ssl') === 'tls'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Timeout = 12;
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);
        $mail->setFrom($settings['smtp_from'], $settings['smtp_from_name'] ?? 'Sintonauta');
        $mail->addAddress($email);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->send();
    } catch (Throwable $e) {
        error_log('Sintonauta correo no enviado ('.get_class($e).')');
        throw new RadioAccountError('No se pudo enviar el correo. Revisa los datos del servidor de correo e inténtalo de nuevo.', 503);
    }
}

function radio_create_invite(array $fields, ?array $config): array
{
    $mode = $fields['mode'] ?? '';
    if (!in_array($mode, ['whatsapp','email'], true)) throw new RadioAccountError('Elige correo o WhatsApp.', 400);
    $email = $mode === 'email' ? radio_email($fields['email'] ?? '') : null;
    $token = bin2hex(random_bytes(32));
    $base = radio_public_base($config);
    $mail = radio_accounts_edit(static function (array &$data) use ($mode,$email,$token): array|RadioAccountError {
        $admin = radio_actor($data, true);
        if(empty($data['site_privacy']['responsable'])||empty($data['site_privacy']['contacto']))sn_fail('Antes de invitar, completa el responsable y el contacto en Administración legal.');
        if (!radio_mail_ready($data['mail'])) return new RadioAccountError('Configura el envío de correo para que los invitados puedan verificar su dirección.', 400);
        if (!radio_limit($data, 'invites-'.$admin['id'], 15, 3600)) return new RadioAccountError('Has generado muchas invitaciones. Espera una hora.', 429);
        if ($email && radio_find_email($data, $email)) return new RadioAccountError('Ya existe una cuenta con ese correo.', 409);
        $data['invites'][hash('sha256',$token)] = ['v101'=>true,'id'=>bin2hex(random_bytes(12)), 'email'=>$email, 'mode'=>$mode,
            'created'=>time(), 'expires'=>time()+604800, 'used'=>null, 'revoked'=>false];
        return $data['mail'];
    });
    $url = $base.'?invite='.$token;
    $out = ['url'=>$url,'expires'=>time()+604800, 'mail_sent'=>false];
    if ($mode === 'email') {
        $site=radio_accounts()['site_privacy'];
        try {
            radio_send_mail($mail, $email, 'Tu invitación a Sintonauta',
                "Te invita ".$site['responsable']." a crear una cuenta privada de Sintonauta. Tu dirección se ha indicado para gestionar esta invitación y verificar tu acceso. Puedes rechazarla ignorando este mensaje o solicitar su retirada a ".$site['contacto'].". Consulta la información de privacidad en ".$base.".\n\nAbre este enlace y elige tu contraseña.\n".$url."\n\nLa invitación caduca en siete días y sirve para una sola cuenta.\n");
            $out['mail_sent'] = true;
        } catch (RadioAccountError $e) { $out['warning'] = $e->getMessage(); }
    }
    return $out;
}

function radio_begin_signup(array $fields): array
{
    $token = is_string($_SESSION['invite_token'] ?? null) ? $_SESSION['invite_token'] : '';
    $email = radio_email($fields['email'] ?? '');
    $name = radio_name($fields['name'] ?? '');
    $hash = radio_new_password($fields);
    $challenge = bin2hex(random_bytes(16));
    $code = (string)random_int(100000, 999999);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $mail = radio_accounts_edit(static function (array &$data) use ($token,$email,$name,$hash,$challenge,$codeHash): array|RadioAccountError {
        $invite = radio_invitation($data, $token);
        if ($invite['email'] !== null && !hash_equals($invite['email'], $email)) return new RadioAccountError('Usa el correo al que se envió esta invitación.', 400);
        if (radio_find_email($data, $email)) return new RadioAccountError('Este correo ya tiene cuenta. Puedes iniciar sesión o recuperar la contraseña.', 409);
        if (!radio_request_limit($data, 'signup', $email, 5, 3600)) return new RadioAccountError('Espera una hora antes de solicitar más códigos.', 429);
        if (!radio_mail_ready($data['mail'])) return new RadioAccountError('Pide a quien te invitó que configure el envío de correo.', 503);
        $data['pending'][$challenge] = ['terms'=>['version'=>SN_TERMS,'at'=>time()],'email'=>$email,'name'=>$name,'password_hash'=>$hash,
            'invite'=>hash('sha256',$token),'code_hash'=>$codeHash,'attempts'=>0,'created'=>time(),
            'expires'=>time()+600,'last_send'=>time()];
        return $data['mail'];
    });
    $_SESSION['signup_challenge'] = $challenge;
    try {
        radio_send_mail($mail, $email, 'Verifica tu cuenta de Sintonauta', "Tu código para activar Sintonauta es ".$code.".\n\nCaduca en diez minutos.\n");
        return ['sent'=>true,'email'=>$email];
    } catch (RadioAccountError $e) {return ['sent'=>false,'email'=>$email,'warning'=>$e->getMessage()];}
}

function radio_resend_signup(): array
{
    $id = $_SESSION['signup_challenge'] ?? '';
    $code = (string)random_int(100000,999999);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $delivery = radio_accounts_edit(static function (array &$data) use ($id,$hash): array|RadioAccountError {
        $pending = is_string($id) ? ($data['pending'][$id] ?? null) : null;
        if (!$pending) return new RadioAccountError('Vuelve al enlace de invitación para solicitar otro código.', 410);
        $invite = $data['invites'][$pending['invite']] ?? null;
        if (!$invite || $invite['used'] || $invite['revoked'] || $invite['expires'] < time()) return new RadioAccountError('La invitación ya no está disponible.',410);
        if (time()-$pending['last_send'] < 60) return new RadioAccountError('Espera un minuto antes de pedir otro código.',429);
        if (!radio_request_limit($data,'signup',$pending['email'],5,3600)) return new RadioAccountError('Espera una hora antes de solicitar más códigos.',429);
        $pending['code_hash']=$hash; $pending['attempts']=0; $pending['last_send']=time(); $pending['expires']=time()+600;
        $data['pending'][$id]=$pending;
        return ['mail'=>$data['mail'],'email'=>$pending['email']];
    });
    radio_send_mail($delivery['mail'],$delivery['email'],'Tu código de Sintonauta',"Tu nuevo código es ".$code.".\n\nCaduca en diez minutos.\n");
    return ['sent'=>true,'email'=>$delivery['email']];
}

function radio_verify_signup(array $fields): array
{
    $id = $_SESSION['signup_challenge'] ?? '';
    $code = $fields['code'] ?? '';
    if (!is_string($code) || !preg_match('/^[0-9]{6}$/D',$code)) throw new RadioAccountError('Introduce las seis cifras del código.',400);
    return radio_accounts_edit(static function (array &$data) use ($id,$code): array|RadioAccountError {
        $pending = is_string($id) ? ($data['pending'][$id] ?? null) : null;
        if (!$pending || $pending['attempts'] >= 5) return new RadioAccountError('El código ha caducado o agotado sus intentos. Solicita otro.',400);
        $data['pending'][$id]['attempts']++;
        if (!password_verify($code,$pending['code_hash'])) return new RadioAccountError('El código no es correcto.',400);
        $invite = $data['invites'][$pending['invite']] ?? null;
        if (!$invite || $invite['used'] || $invite['revoked'] || $invite['expires'] <= time()) return new RadioAccountError('La invitación ya no está disponible.',410);
        if (radio_find_email($data,$pending['email'])) return new RadioAccountError('Este correo ya tiene una cuenta.',409);
        $user = radio_account_record($pending['name'],$pending['email'],$pending['password_hash'],'member');
        if(isset($pending['terms'])){$user['terms']=$pending['terms'];$user['terms_history']=[$user['terms']];}
        $data['users'][$user['id']]=$user;
        $data['invites'][$pending['invite']]['used']=$user['id'];
        foreach ($data['pending'] as $key=>$value) if ($value['invite']===$pending['invite']) unset($data['pending'][$key]);
        return $user;
    });
}

function radio_recovery(array $fields, ?array $config): array
{
    $email = radio_email($fields['email'] ?? '');
    $token = bin2hex(random_bytes(32));
    $url = radio_public_base($config).'?reset='.$token;
    $delivery = radio_accounts_edit(static function (array &$data) use ($email,$token): ?array {
        if (!radio_request_limit($data,'recovery',$email,5,3600)) return null;
        $u = radio_find_email($data,$email);
        if (!$u || !$u['active'] || !radio_mail_ready($data['mail'])) return null;
        $data['resets'][hash('sha256',$token)]=['user'=>$u['id'],'version'=>$u['version'],'expires'=>time()+1800];
        return $data['mail'];
    });
    if ($delivery) {
        try {radio_send_mail($delivery,$email,'Recupera tu acceso a Sintonauta',"Abre este enlace para elegir una nueva contraseña.\n\n".$url."\n\nCaduca en treinta minutos.\n");}
        catch (RadioAccountError $e) { /* Keep the public response independent of account existence. */ }
    }
    return ['message'=>'Si el correo tiene una cuenta activa y el envío está configurado, recibirás un enlace.'];
}

function radio_reset_password(array $fields): void
{
    $token = is_string($_SESSION['reset_token'] ?? null) ? $_SESSION['reset_token'] : '';
    $hash = radio_new_password($fields);
    radio_accounts_edit(static function (array &$data) use ($token,$hash): void {
        $key=hash('sha256',$token);
        $reset=$data['resets'][$key] ?? null;
        $user=$reset ? ($data['users'][$reset['user']] ?? null) : null;
        if (!$reset || !$user || !$user['active'] || $reset['expires']<=time() || $reset['version']!==$user['version']) throw new RadioAccountError('El enlace ha caducado o ya se ha utilizado.',410);
        $user['password_hash']=$hash; $user['version']++;
        $data['users'][$user['id']]=$user;
        foreach ($data['resets'] as $id=>$row) if ($row['user']===$user['id']) unset($data['resets'][$id]);
    });
    unset($_SESSION['reset_token']);
}

function radio_save_mail(array $fields): array
{
    return radio_accounts_edit(static function (array &$data) use ($fields): array {
        radio_actor($data,true);
        $mail=$data['mail'];
        $host=trim(is_string($fields['host'] ?? null) ? $fields['host'] : '');
        if (!preg_match('/^(?=.{1,253}$)[a-zA-Z0-9][a-zA-Z0-9.-]*$/D',$host)) throw new RadioAccountError('Introduce el nombre del servidor SMTP.',400);
        $port=filter_var($fields['port'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        $security=$fields['security'] ?? '';
        if (!$port || !in_array($security,['ssl','tls'],true)) throw new RadioAccountError('Revisa el puerto y el cifrado del correo.',400);
        $username=trim(is_string($fields['username'] ?? null) ? $fields['username'] : '');
        $password=is_string($fields['smtp_password'] ?? null) ? $fields['smtp_password'] : '';
        if ($username==='' || strlen($username)>254 || preg_match('/[\r\n]/',$username)) throw new RadioAccountError('Introduce el usuario SMTP.',400);
        if($password==='' && ($host!==($mail['smtp_host']??'') || $port!==(int)($mail['smtp_port']??0) || $username!==($mail['smtp_user']??'') || $security!==($mail['smtp_security']??'')))sn_fail('Vuelve a introducir la contraseña del correo al cambiar de servidor, puerto, cifrado o usuario.');
        $mail['smtp_host']=$host; $mail['smtp_port']=$port; $mail['smtp_security']=$security; $mail['smtp_user']=$username;
        $mail['smtp_from']=radio_email($fields['from'] ?? '');
        $mail['smtp_from_name']='Sintonauta';
        if ($password!=='') $mail['smtp_password']=$password;
        if (!radio_mail_ready($mail)) throw new RadioAccountError('Introduce también la contraseña del correo.',400);
        $data['mail']=$mail;
        return ['message'=>'Configuración de correo guardada.'];
    });
}

function radio_account_dashboard(): array
{
    $data=radio_accounts(); $u=radio_actor($data);
    $out=['user'=>radio_public_user($u)];
    if ($u['role']!=='admin') return $out;
    $out['mail']=$data['mail'];
    unset($out['mail']['smtp_password']);
    $out['mail']['configured']=radio_mail_ready($data['mail']);
    $out['users']=array_map('radio_public_user',array_values($data['users']));
    $out['invites']=array_values($data['invites']);
    $out['invites']=array_slice(array_reverse($out['invites']),0,60);
    return $out;
}

function radio_save_listening_point(mixed $payload,array $fields=[]): array
{
    $mark = is_string($payload) && strlen($payload) <= 8192 ? json_decode($payload, true) : null;
    if (!is_array($mark) || !is_string($mark['show'] ?? null) || strlen($mark['show'])>150 || !is_string($mark['episode'] ?? null)
        || !preg_match('/^[a-f0-9]{64}$/D', $mark['episode']) || !is_string($mark['title'] ?? null)
        || !is_int($mark['position'] ?? null) || $mark['position'] < 0
        || !is_int($mark['page'] ?? null) || $mark['page'] < 1 || $mark['page'] > 5000
        || !is_bool($mark['finished'] ?? null) || (isset($mark['preview'])&&!is_bool($mark['preview'])) || !is_int($mark['updated'] ?? null) || $mark['updated'] <= 0
        || $mark['updated'] > (int)(microtime(true) * 1000) + 60000) {
        throw new RadioAccountError('Punto de escucha inválido.', 400);
    }
    $listId=$mark['list'] ?? null;
    if ($listId!==null && (!is_string($listId) || !preg_match('/^[a-f0-9]{24}$/D',$listId)))
        throw new RadioAccountError('Lista de reproducción inválida.',400);
    $listener=radio_listener();
    $fromList=false;
    $fromSaved=false;
    if ($listId!==null || !in_array($mark['show'],$listener['podcasts'] ?? RADIO_DEFAULT_PODCASTS,true)) {
        require_once __DIR__.'/podcast-library.php';
        [$fromList,$fromSaved]=radio_podcast_library($listener['id'],static fn(array &$state): array => [
            $listId!==null && ($state['lists'][$listId]['episodes'][$mark['episode']]['show']['id'] ?? null)===$mark['show'],
            isset(radio_saved_podcast($state,$mark['show'])[$mark['episode']]) || radio_download_details($listener,['show'=>$mark['show'],'episode'=>$mark['episode']]+$fields)!==null
        ]);
    }
    return radio_edit_listener(static function(array &$user) use ($mark,$listId,$fromList,$fromSaved): array {
        if($mark['updated']<=($user['history_cleared']??0))return ['updated'=>$user['history_cleared']];
        $saved = $user['listening_point'] ?? null;
        if (!$fromSaved && !$fromList && !in_array($mark['show'], $user['podcasts'] ?? RADIO_DEFAULT_PODCASTS, true)) {
            throw new RadioAccountError('El podcast ya no está en tu colección.', 404);
        }
        $ptState=sn_pt_record($user,$mark);
        if ($mark['updated'] <= ($saved['updated'] ?? 0)) return ['updated'=>$saved['updated'],'episode_state'=>$ptState];
        $user['listening_point'] = [
            'show'=>$mark['show'], 'list'=>$fromList ? $listId : null,
            'showName'=>radio_text(is_string($mark['showName'] ?? null) ? $mark['showName'] : '',160),
            'episode'=>$mark['episode'], 'title'=>radio_text($mark['title'], 360),
            'page'=>$mark['page'], 'publishedAt'=>is_int($mark['publishedAt'] ?? null) ? $mark['publishedAt'] : null,
            'position'=>$mark['position'], 'duration'=>is_int($mark['duration']??null)&&$mark['duration']>0&&$mark['duration']<=31536000?$mark['duration']:null, 'updated'=>$mark['updated'], 'finished'=>$mark['finished'], 'preview'=>($mark['preview']??false)===true
        ];
        return ['updated'=>$mark['updated'],'episode_state'=>$ptState];
    });
}

function radio_account_action(string $action, array $fields, ?array $config): array
{
    if(str_starts_with($action,'sn_'))return sn_action($action,$fields);
    if(in_array($action,['mail_save','active'],true)){radio_actor(radio_accounts(),true);sn_reauth($fields);}
    switch ($action) {
        case 'art_choice':
            if(!in_array($fields['enabled']??null,['0','1'],true))sn_fail('Opción incorrecta.');
            return radio_edit_listener(static function(array &$u)use($fields):array{
                $u['external_art']=['enabled'=>$fields['enabled']==='1','updated'=>time()];
                return ['enabled'=>$u['external_art']['enabled']];
            });
        case 'ivoox_state':
            $listener=radio_listener();
            return ['id'=>$listener['id'],'choice'=>rp_choice($listener),'notice'=>$GLOBALS['rpNotice']];
        case 'ivoox_choice': return rp_save_choice($fields);
        case 'site_privacy': sn_fail('Usa el panel de información legal.',410);
        case 'navigation': return radio_save_navigation($fields);
        case 'home': return sn_home_action($fields);
        case 'podcast_tools': return sn_pt_action($fields);
        case 'playlists':
        case 'favorites':
        case 'download_reference':
        case 'pod_news':
            require_once __DIR__.'/podcast-library.php';
            if ($action==='download_reference') return radio_download_reference($fields);
            if ($action==='favorites') return radio_favorites($fields);
            return $action === 'pod_news' ? radio_podcast_news($fields) : radio_playlists($fields);
        case 'pi_preferences':
            require_once __DIR__.'/podcast-discovery.php';
            try { $prefs=pi_filters($fields['filters'] ?? null); }
            catch (InvalidArgumentException $err) { throw new RadioAccountError($err->getMessage(),400); }
            return radio_edit_listener(static function(array &$listener) use ($prefs): array {
                // Una selección vacía guarda la elección de todos los idiomas.
                $listener['pi_preferences']=$prefs;
                return ['saved'=>true];
            });
        case 'listening_point': return radio_save_listening_point($fields['point'] ?? null,$fields);
        case 'fuentes':
            require_once __DIR__.'/fuentes.php';
            return sf_request($fields);
        case 'opml_export':
        case 'opml':
            require_once __DIR__.'/opml.php';
            sn_opml_request();
            if ($action==='opml_export') sn_opml_download();
            return sn_opml_import($fields);
        case 'podcasts':
            require_once __DIR__.'/podcasts.php';
            $id = $fields['id'] ?? '';
            if (!is_string($id)) throw new RadioAccountError('Podcast desconocido.',400);
            $operation = $fields['operation'] ?? '';
            $fromIndex = (bool)preg_match('/^pi-[a-f0-9]{64}$/D', $id);
            $candidate = null;
            if ($fromIndex && $operation === 'add') {
                $actor = radio_listener();
                $candidate = $actor['podcast_index'][$id] ?? podcast_index_candidate($id, $fields['query'] ?? null, $fields['entry'] ?? null);
            }
            $result = radio_edit_listener(static function(array &$user) use ($fields, $id, $operation, $fromIndex, $candidate): array {
                $ids = $user['podcasts'] ?? RADIO_DEFAULT_PODCASTS;
                $catalog = podcast_user_catalog($user);
                if ($candidate !== null) $catalog[$id] = $candidate;
                if($operation==='add'&&isset($catalog[$id]))sn_show_guard($catalog[$id]);
                if (!isset($catalog[$id]) && !($fromIndex && in_array($operation, ['remove','move'], true))) {
                    throw new RadioAccountError('Podcast desconocido.',400);
                }
                if($operation==='add')sn_pi_guard($catalog,$ids,$id);
                $position = array_search($id,$ids,true);
                $error = null;
                switch ($operation) {
                    case 'add':
                        if ($position === false) {
                            $ids[] = $id;
                            $user['subscription_start'][$id] = ['token'=>bin2hex(random_bytes(8)), 'at'=>time()];
                        }
                        if ($candidate !== null) $user['podcast_index'][$id] = $candidate;
                        break;
                    case 'remove':
                        if ($position !== false) array_splice($ids,$position,1);
                        unset($user['podcast_index'][$id], $user['subscription_start'][$id]);
                        break;
                    case 'move':
                        $anchor = $fields['anchor'] ?? '';
                        $side = $fields['side'] ?? '';
                        if (!is_string($anchor) || $anchor === $id || (!isset($catalog[$anchor]) && !preg_match('/^pi-[a-f0-9]{64}$/D', $anchor)) || !in_array($side, ['before','after'], true)) {
                            throw new RadioAccountError('Selecciona otro podcast como destino.',400);
                        }
                        if ($position === false || !in_array($anchor,$ids,true)) {
                            $error = 'La colección ha cambiado en otra sesión. Ya ves el orden actual.';
                            break;
                        }
                        array_splice($ids,$position,1);
                        $at = array_search($anchor,$ids,true) + ($side === 'after' ? 1 : 0);
                        array_splice($ids,$at,0,[$id]);
                        break;
                    default: throw new RadioAccountError('Operación desconocida.',400);
                }
                if ($error === null) $user['podcasts'] = $ids;
                return ['ids'=>$ids, 'error'=>$error, 'podcasts'=>array_values(array_intersect_key($catalog, array_flip($ids)))];
            });
            if ($result['error'] !== null) http_response_code(409);
            return $result;
        case 'me': return radio_account_dashboard();
        case 'invite': return radio_create_invite($fields,$config);
        case 'mail_save': return radio_save_mail($fields);
        case 'mail_test':
            $data=radio_accounts();$u=radio_actor($data,true);
            radio_accounts_edit(static function(array &$d) use($u): void {
                radio_actor($d,true);
                if (!radio_limit($d,'mail-test-'.$u['id'],5,3600)) throw new RadioAccountError('Espera antes de enviar otra prueba.',429);
            });
            radio_send_mail($data['mail'],$u['email'],'Prueba de correo de Sintonauta','El envío de Sintonauta funciona. Puedes invitar a otras personas.');
            return ['message'=>'El servidor de correo ha aceptado el mensaje de prueba. Comprueba tu bandeja de entrada.'];
        case 'revoke':
            return radio_accounts_edit(static function(array &$data) use($fields): array {
                radio_actor($data,true);
                foreach ($data['invites'] as &$invite) if ($invite['id']===($fields['id'] ?? null) && !$invite['used']) $invite['revoked']=true;
                return ['message'=>'Invitación cancelada.'];
            });
        case 'active':
            return radio_accounts_edit(static function(array &$data) use($fields): array {
                radio_actor($data,true);
                $id=$fields['id'] ?? '';
                $target=is_string($id)?($data['users'][$id]??null):null;
                if (!$target || $target['role']==='admin'||(!empty($target['deletion_requested'])&&!$target['active'])) throw new RadioAccountError('Selecciona una cuenta invitada.',400);
                if (!in_array($fields['active'] ?? null,['0','1'],true)) throw new RadioAccountError('Estado no válido.',400);
                $active=$fields['active']==='1';
                if ($target['active']!==$active) {$target['active']=$active; $target['version']++; $data['users'][$id]=$target;}
                return ['message'=>$active?'Cuenta activada.':'Cuenta desactivada.'];
            });
        case 'password':
            $hash=radio_new_password($fields);
            $fresh=radio_accounts_edit(static function(array &$data) use($fields,$hash): array|RadioAccountError {
                $u=radio_actor($data);
                if (!radio_request_limit($data,'password',$u['id'])) return new RadioAccountError('Espera quince minutos antes de reintentarlo.',429);
                $old=is_string($fields['current']??null)?$fields['current']:'';
                if (!password_verify($old,$u['password_hash'])) return new RadioAccountError('La contraseña actual no es correcta.',403);
                $u['password_hash']=$hash;$u['version']++;$data['users'][$u['id']]=$u;
                return $u;
            });
            radio_device_forget();
            radio_start_session($fresh);
            return ['message'=>'Contraseña actualizada.','csrf'=>$_SESSION['csrf']];
        default: throw new RadioAccountError('Operación desconocida.',404);
    }
}
