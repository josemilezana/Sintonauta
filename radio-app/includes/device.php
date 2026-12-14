<?php
declare(strict_types=1);

// El token aleatorio solo viaja en una cookie HttpOnly. En usuarios.php se
// guarda su resumen junto a la versión de la cuenta y una fecha de caducidad.
const RADIO_DEVICE_TTL = 90 * 86400;

function radio_device_name(): string { return session_name().'_device'; }

function radio_device_token(): string
{
    $token=$_COOKIE[radio_device_name()] ?? '';
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/D',$token) ? $token : '';
}

function radio_device_cookie(string $token,int $expires): void
{
    $params=session_get_cookie_params();
    setcookie(radio_device_name(), $token, [
        'expires'=>$expires, 'path'=>$params['path'], 'secure'=>$params['secure'],
        'httponly'=>true, 'samesite'=>'Lax',
    ]);
}

// El identificador de descargas, la plaza y el CSRF sobreviven al reciclado
// de la sesión PHP. Ninguno permite calcular la cookie ni sustituirla.
function radio_device_bind(string $token,array $entry): void
{
    $_SESSION['device_hash']=hash('sha256',$token);
    $_SESSION['device_session']=$entry['offline'];
    $_SESSION['csrf']=hash_hmac('sha256','sintonauta-csrf-v1',$token);
}

function radio_device_forget(): void
{
    $keys=[];
    if ($token=radio_device_token()) $keys[]=hash('sha256',$token);
    if (isset($_SESSION['device_hash'])) $keys[]=$_SESSION['device_hash'];
    if ($keys) {
        radio_accounts_edit(static function(array &$data) use ($keys): void {
            foreach ($keys as $k) unset($data['devices'][$k]);
        });
    }
    if ($keys || isset($_COOKIE[radio_device_name()])) radio_device_cookie('',1);
    unset($_COOKIE[radio_device_name()],$_SESSION['device_hash']);
}

function radio_device_login(array $user): void
{
    radio_device_forget();
    radio_start_session($user);
    if (($_POST['remember'] ?? '')!=='1') return;
    $token=bin2hex(random_bytes(32));
    $key=hash('sha256',$token);
    $entry=['uid'=>$user['id'],'version'=>$user['version'],'expires'=>time()+RADIO_DEVICE_TTL,
            'offline'=>bin2hex(random_bytes(16)),'seat'=>$_SESSION['seat']];
    radio_accounts_edit(static function(array &$data) use ($entry,$key): void {
        if (!radio_device_valid($data,$entry)) throw new RadioAccountError('Vuelve a iniciar sesión.',401);
        $owned=[];
        foreach ($data['devices'] ?? [] as $k=>$v) {
            if ($v['uid']===$entry['uid']) $owned[$k]=$v['expires'];
        }
        asort($owned,SORT_NUMERIC);
        foreach (array_slice(array_keys($owned),0,max(0,count($owned)-15)) as $old) unset($data['devices'][$old]);
        $data['devices'][$key]=$entry;
    });
    radio_device_cookie($token,$entry['expires']);
    radio_device_bind($token,$entry);
}

function radio_device_resume(array $data,?array $current,bool $logout): ?array
{
    $token=radio_device_token();
    if ($token==='' || !empty($_SESSION['guest'])) return $current;
    $key=hash('sha256',$token);
    $entry=$data['devices'][$key] ?? null;
    if (!radio_device_valid($data,$entry)) {
        radio_device_cookie('',1);
        return $current;
    }
    if ($current && ($_SESSION['device_hash'] ?? '')!==$key) return $current;
    if (!$current) {
        $current=$data['users'][$entry['uid']];
        // Se comprueba el aforo antes de crear la sesión. La baja ha de
        // funcionar incluso con el aforo lleno y una sesión PHP caducada.
        $_SESSION['seat']=$entry['seat'];
        if ($logout) {
            // Un formulario de aforo completo usa el CSRF de la sesión actual.
            if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) {
                radio_device_bind($token,$entry);
            }
            return null;
        }
        $pending=array_intersect_key($_SESSION,array_flip(['reset_token','invite_token','signup_challenge']));
        radio_start_session($current);
        $_SESSION+=$pending;
        radio_device_bind($token,$entry);
    }
    if (!$logout && $entry['expires'] <= time()+RADIO_DEVICE_TTL-86400) {
        $expiry=radio_accounts_edit(static function(array &$latest) use ($key): int {
            if (!radio_device_valid($latest,$latest['devices'][$key] ?? null)) {
                throw new RadioAccountError('Vuelve a iniciar sesión.',401);
            }
            return $latest['devices'][$key]['expires']=time()+RADIO_DEVICE_TTL;
        });
        radio_device_cookie($token,$expiry);
    }
    return $current;
}
