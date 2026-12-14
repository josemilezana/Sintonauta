<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
require_once __DIR__.'/runtime.php';
$local = radio_local_request();
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!$local && !$secure) { http_response_code(403); exit('Abre esta aplicación mediante HTTPS.'); }
$base = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
session_name('radioapp_' . substr(hash('sha256', dirname(__DIR__)),0,12));
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_set_cookie_params(['lifetime'=>0,'path'=>$base,'secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
try {
    $config = radio_bootstrap();
} catch (Throwable $err) {
    http_response_code(503);
    error_log('Sintonauta: revisa las rutas de configuración y datos.');
    exit('Revisa la configuración y el acceso al directorio de datos.');
}
require_once __DIR__.'/proteccion.php';
require_once __DIR__.'/privacidad.php';
sn_guestless();
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https: blob:; media-src 'self' https: blob:; connect-src 'self' https: blob:; worker-src 'self' blob:");
require_once __DIR__.'/directory.php';
require_once __DIR__.'/accounts.php';
require_once __DIR__.'/dial.php';
require_once __DIR__.'/presence.php';
function e(string $s): string { return htmlspecialchars($s,ENT_QUOTES,'UTF-8'); }
function radio_redirect(string $target = './'): never { header('Location: '.$target, true, 303); exit; }
function radio_csrf(): void {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) throw new RadioAccountError('El formulario ha caducado. Recarga la página.',403);
}
function radio_json_error(Throwable $err): never {
    $code = $err instanceof RadioAccountError ? $err->getCode() : 503;
    http_response_code($code >= 400 && $code <= 599 ? $code : 503);
    echo json_encode(['error'=>$err instanceof RadioAccountError ? $err->getMessage() : 'No se pudo completar la operación. Vuelve a intentarlo.'], JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
try { $accounts = radio_accounts(); }
catch (RadioAccountError $err) { http_response_code(503); exit(e($err->getMessage())); }
$needsOwner = !$accounts['users'];
$user = null;
try { $user = radio_actor($accounts); } catch (RadioAccountError $err) { /* Guest or expired session. */ }
require_once __DIR__.'/device.php';
$isApi = (bool)array_intersect(['account','directory','podcast','pod_browse','pod_index','pod_directory','presence','download_audio'],array_keys($_GET));
$logout = !$isApi && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout';
$resumeError=null;
try { $user=radio_device_resume($accounts,$user,$logout); }
catch (RadioAccountError $err) {
    if ($isApi) { header('Content-Type: application/json; charset=utf-8'); radio_json_error($err); }
    $user=null;
    $resumeError=$err;
}
$auth = $user !== null;
$guest=false;
$access=$auth;
if($auth&&!$logout){
 $_SESSION['last']=time();
 try{ sn_track($accounts,$user);sn_maintenance($accounts); }
 catch(Throwable $err){if($isApi)radio_json_error($err);http_response_code(503);exit('Vuelve a entrar o revisa los permisos de datos.');}
}
$snPolicy=sn_policy($accounts);
$rpNotice=rp_notice(rp_public_settings($accounts,$config));
$rpChoice=$access ? rp_choice($guest ? radio_listener() : $user) : 'ask';

$error = ''; $notice = is_string($_SESSION['flash'] ?? null) ? $_SESSION['flash'] : ''; unset($_SESSION['flash']);
$page = $needsOwner ? 'initialize' : (isset($_GET['signup']) ? 'signup' : (isset($_GET['verify']) ? 'verify' : (isset($_GET['forgot']) ? 'forgot' : (isset($_GET['reset-password']) ? 'reset' : 'login'))));
if ($resumeError) { $error=$resumeError->getMessage(); $page='full'; http_response_code($resumeError->getCode()); }
if (isset($_GET['invite'])) {
    try {
        $token = is_string($_GET['invite']) ? $_GET['invite'] : '';
        radio_invitation($accounts,$token);
        $_SESSION['invite_token'] = $token; unset($_SESSION['signup_challenge']);
        radio_redirect('?signup');
    } catch (RadioAccountError $err) { $error = $err->getMessage(); $page='invalid'; http_response_code($err->getCode()); }
}
if (isset($_GET['reset'])) {
    $token = is_string($_GET['reset']) ? $_GET['reset'] : '';
    if (preg_match('/^[a-f0-9]{64}$/D',$token)) {
        $_SESSION['reset_token']=$token; radio_redirect('?reset-password');
    }
    $error='El enlace de recuperación no es válido.'; $page='invalid'; http_response_code(410);
}
if (isset($_GET['presence'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!$access) throw new RadioAccountError('Vuelve a entrar en Sintonauta.',401);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new RadioAccountError('Método no permitido.',405);
        radio_csrf();
        $newLimit = null;
        if (isset($_POST['limit'])) {
            radio_actor($accounts,true);
            $newLimit = filter_var($_POST['limit'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($newLimit === false) throw new RadioAccountError('Introduce un número entero de plazas mayor que cero.',400);
        }
        $summary = radio_seat($user,$newLimit);
        echo json_encode($summary+['policy'=>sn_policy($accounts)['changed'],'notice'=>$rpNotice,'ivoox'=>$rpChoice,'cleared'=>$user['history_cleared']??0]);
    } catch (Throwable $err) { radio_json_error($err); }
    exit;
}
if ($access && !$logout && time() - ($_SESSION['seat_seen'] ?? 0) >= 45) {
    try { radio_seat($user); }
    catch (RadioAccountError $err) {
        if ($isApi) { header('Content-Type: application/json; charset=utf-8'); radio_json_error($err); }
        $access=false; $error=$err->getMessage(); $page='full'; http_response_code($err->getCode());
    }
}
if (isset($_GET['account'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $action = is_string($_GET['account']) ? $_GET['account'] : '';
        if (!$access) throw new RadioAccountError('Vuelve a entrar en Sintonauta.',401);
        if ($guest && !in_array($action,['me','ivoox_state','ivoox_choice','podcasts','playlists','favorites','download_reference','pod_news','pi_preferences','listening_point','navigation'],true))
            throw new RadioAccountError('Esta acción requiere una cuenta registrada.',403);
        if (($action === 'me' && $_SERVER['REQUEST_METHOD'] !== 'GET') || ($action !== 'me' && $_SERVER['REQUEST_METHOD'] !== 'POST')) throw new RadioAccountError('Método no permitido.',405);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') radio_csrf();
        if (in_array($action, ['podcasts','playlists','favorites','download_reference','pod_news'],true)) session_write_close();
        $response = $guest && $action==='me' ? ['user'=>radio_public_user(radio_listener())] : radio_account_action($action,$_POST,$config);
        echo json_encode($response,JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $err) { radio_json_error($err); }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['directory']) && !isset($_GET['download_audio'])) {
    try {
        radio_csrf();
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action === 'logout') {
            if ($auth && !empty($_POST['nav_section'])) {
                try { radio_save_navigation($_POST); }
                catch (Throwable $err) { error_log('Sintonauta: no se pudo guardar la pestaña al salir.'); }
            }
            if ($auth && !empty($_POST['point'])) {
                try { radio_save_listening_point($_POST['point'],$_POST); }
                catch (Throwable $err) { error_log('Sintonauta: no se pudo guardar el punto de escucha al salir.'); }
            }
            if(isset($_SESSION['sn_session']))radio_accounts_edit(static function(array &$d){unset($d['sessions'][$_SESSION['sn_session']]);});
            radio_device_forget();
            if (isset($_SESSION['seat'])) radio_presence($_SESSION['seat'],null);
            $invite = $_SESSION['invite_token'] ?? null;
            $_SESSION=[]; session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32));
            if ($invite && ($_POST['continue_invite'] ?? '') === '1') { $_SESSION['invite_token']=$invite; radio_redirect('?signup'); }
            radio_redirect();
        }
        if(in_array($action,['signup','initialize'],true))sn_terms($_POST);
        if ($auth && $action !== 'reset') throw new RadioAccountError('Ya has iniciado sesión.',409);
        switch ($action) {
            case 'initialize':
                $page='initialize';
                $fresh = radio_initialize($_POST,$config,$local,require dirname(__DIR__).'/stations.php');
                radio_device_login($fresh); radio_redirect();
            case 'login':
                $page='login'; $fresh=radio_login($_POST); radio_device_login($fresh); radio_redirect();
            case 'signup':
                $page='signup'; $delivery=radio_begin_signup($_POST);
                $_SESSION['flash']=$delivery['sent'] ? 'Te hemos enviado el código de verificación.' : $delivery['warning'];
                radio_redirect('?verify');
            case 'verify':
                $page='verify'; $fresh=radio_verify_signup($_POST); radio_device_login($fresh); radio_redirect();
            case 'resend':
                $page='verify'; radio_resend_signup(); $_SESSION['flash']='Hemos enviado un código nuevo.'; radio_redirect('?verify');
            case 'forgot':
                $page='forgot'; $notice=radio_recovery($_POST,$config)['message']; break;
            case 'reset':
                $page='reset'; radio_reset_password($_POST); radio_device_forget();
                $_SESSION=[]; session_regenerate_id(true); $_SESSION['flash']='Contraseña actualizada. Ya puedes iniciar sesión.'; radio_redirect();
            default: throw new RadioAccountError('Formulario desconocido.',400);
        }
    } catch (RadioAccountError $err) { $error=$err->getMessage(); http_response_code($err->getCode()); }
    catch (Throwable $err) { $error='No se pudo completar la operación. Revisa los permisos de datos-radio.'; http_response_code(503); error_log('Sintonauta cuenta: '.get_class($err)); }
}
$invitation = null; $pending = null;
if (in_array($page,['signup','verify'],true)) {
    try {
        $invitation=radio_invitation(radio_accounts(),$_SESSION['invite_token'] ?? '');
        if ($page==='verify') {
            $pending=radio_accounts()['pending'][$_SESSION['signup_challenge'] ?? ''] ?? null;
            if (!$pending || $pending['expires']<=time()) { $page='signup'; $notice='Solicita un código nuevo: el anterior ha caducado.'; }
        }
    } catch (RadioAccountError $err) { $page='invalid'; $error=$err->getMessage(); http_response_code(410); }
}
if ($page==='reset') {
    $reset=radio_accounts()['resets'][hash('sha256',$_SESSION['reset_token'] ?? '')] ?? null;
    if (!$reset || $reset['expires']<=time()) { $page='invalid'; $error='El enlace ha caducado o ya se ha utilizado.'; http_response_code(410); }
}
$showGate = !$access || in_array($page,['signup','verify','reset','invalid'],true);
