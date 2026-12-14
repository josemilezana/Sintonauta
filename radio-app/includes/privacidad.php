<?php
declare(strict_types=1);
// Solo se publican los campos expresamente guardados para la instalación.
function rp_https(mixed $value): bool {
    if (!is_string($value) || strlen($value)>1024 || !filter_var($value,FILTER_VALIDATE_URL)) return false;
    $parts=parse_url($value);
    return ($parts['scheme']??'')==='https' && !isset($parts['user']) && !isset($parts['pass'])
        && !empty($parts['host']) && !str_contains($value,'\\');
}
function rp_valid_email(string $email): bool {
    return filter_var($email,FILTER_VALIDATE_EMAIL)!==false && !strpbrk($email,'?#%&"');
}
function rp_public_settings(array $accounts,array $config): array {
    $out=[];
    foreach (['responsable','contacto','politica','source_url'] as $key) {
        $raw=$accounts['site_privacy'][$key]??'';
        $out[$key]=is_string($raw)?$raw:'';
    }
    $source=getenv('RADIOAPP_SOURCE_URL') ?: ($config['source_url']??'');
    if ($source!=='') $out['source_url']=$source;
    foreach (['source_url','politica'] as $k) if (!rp_https($out[$k])) $out[$k]='';
    if (!rp_valid_email($out['contacto'])) $out['contacto']='';
    return $out;
}
function rp_notice(array $site): string {
    return 'ivoox-3-'.substr(hash('sha256',json_encode([$site['responsable'],$site['contacto'],$site['politica']],JSON_THROW_ON_ERROR)),0,20);
}
function rp_choice(array $actor): string {
    $record=$actor['ivoox_choice']??[];
    return ($record['notice']??'')===($GLOBALS['rpNotice']??null) && in_array($record['choice']??'',['allow','deny'],true)
        ? $record['choice'] : 'ask';
}
function rp_ivoox_host(mixed $url): bool {
    if (!is_string($url)) return false;
    $host=rtrim((string)parse_url($url,PHP_URL_HOST),'.');
    return (bool)preg_match('~(?:^|\.)(?:ivoox\.(?:com|es|net|fm)|ivooxcdn\.com)$~iD',$host);
}
function rp_ivoox_show(array $show): bool {
    $platform=rtrim(trim((string)($show['meta']['host']??'')),'.');
    return strcasecmp((string)($show['provider']??''),'ivoox')===0 || rp_ivoox_host($show['feed']??'')
        || (bool)preg_match('~^ivoox[-:]~i',(string)($show['id']??''))
        || strcasecmp($platform,'ivoox')===0 || rp_ivoox_host('https://'.$platform);
}
function rp_ivoox_blocked(array $show): bool {
    return rp_ivoox_show($show) && ($GLOBALS['rpChoice']??'ask')!=='allow';
}
function rp_check_ivoox(array $show): void {
    if(function_exists('sn_show_guard'))sn_show_guard($show);
    if (rp_ivoox_blocked($show)) throw new RadioAccountError('La conexión con iVoox está desactivada. Puedes cambiarla en Mi cuenta.',403);
}
function rp_save_choice(array $fields): array {
    $decision=$fields['choice']??null;
    if (!in_array($decision,['allow','deny'],true)) throw new RadioAccountError('Elección no válida.',400);
    $notice=$GLOBALS['rpNotice'];
    if (($fields['notice']??null)!==$notice) throw new RadioAccountError('El aviso ha cambiado. Recarga la página.',409);
    return radio_edit_listener(static function(array &$actor) use ($decision,$notice): array {
        if(!isset($actor['consent_log'])&&isset($actor['ivoox_choice']))$actor['consent_log'][]=$actor['ivoox_choice'];
        $actor['consent_log'][]=$actor['ivoox_choice']=['choice'=>$decision,'notice'=>$notice,'at'=>time()];
        return ['choice'=>$decision,'notice'=>$notice];
    });
}
