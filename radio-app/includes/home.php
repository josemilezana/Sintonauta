<?php
declare(strict_types=1);

require_once __DIR__.'/stats.php';

const SN_HOME_MODULES = ['greeting','resume','stations','news','recent','discover','stats'];
const SN_HOME_DAYS = 30;

function sn_home_order(mixed $value): array {
    if (!is_array($value) || count($value)>count(SN_HOME_MODULES)) throw new RadioAccountError('Orden no válido.',400);
    foreach ($value as $id) if (!is_string($id) || !in_array($id,SN_HOME_MODULES,true)) throw new RadioAccountError('Módulo desconocido.',400);
    return array_values(array_unique($value));
}
function sn_home_data(array $u): array {
    $h=$u['home'] ?? [];
    $cut=gmdate('Y-m-d',time()-(SN_HOME_DAYS-1)*86400);
    $days=array_filter($h['days']??[],static fn($k)=>$k >= $cut,ARRAY_FILTER_USE_KEY);
    $recent=array_values(array_filter($h['recent']??[],static fn($r)=>($r['at']??0)>=time()-SN_HOME_DAYS*86400));
    $order=array_values(array_unique(array_merge(array_values(array_intersect(is_array($h['order']??null)?$h['order']:[],SN_HOME_MODULES)),SN_HOME_MODULES)));
    $hidden=array_values(array_intersect(is_array($h['hidden']??null)?$h['hidden']:[],SN_HOME_MODULES));
    // One-time restoration of the Statistics module after the dev1 upgrade.
    if(empty($h['stats_layout_v2']))$hidden=array_values(array_diff($hidden,['stats']));
    return ['order'=>$order,'hidden'=>$hidden,
        'tracking'=>($h['tracking']??false)===true,'tracking_changed'=>$h['tracking_changed']??null,'epoch'=>$h['epoch']??'',
        'days'=>$days,'recent'=>$recent,'statsRetention'=>sn_stats_retention($h)];
}
// Maintenance runs with normal authenticated activity; inactive installations have no scheduler.
function sn_home_prune(array &$u): void {
    if (!isset($u['home'])) return;
    $h=&$u['home'];sn_stats_archive($h,time());$view=sn_home_data($u);
    $h['days']=$view['days'];$h['recent']=$view['recent'];
    $h['seen']=array_filter($h['seen']??[],static fn($at)=>$at>time()-7200);
}
function sn_home_clear(array &$u): void {
    if (!isset($u['home'])) return;
    unset($u['home']['days'],$u['home']['recent'],$u['home']['seen'],$u['home']['stats_archive'],$u['home']['stats_hours']);
    $u['home']['epoch']=bin2hex(random_bytes(16));
}
function sn_home_action(array $fields): array {
    $op=$fields['operation']??'read';
    if ($op==='read') return sn_home_data(radio_listener());
    if (in_array($op,['statistics','stats_retention','stats_csv'],true)) {
        if (!empty($GLOBALS['guest'])) throw new RadioAccountError('Las estadísticas requieren una cuenta registrada.',403);
        if ($op==='statistics') return sn_stats_report(radio_listener());
        if ($op==='stats_csv') sn_stats_download($fields);
        $choice=$fields['retention']??null;
        if (!is_string($choice)||!in_array($choice,SN_STATS_RETENTION,true)) throw new RadioAccountError('Plazo no válido.',400);
        return radio_edit_listener(static function(array &$u)use($choice):array {
            sn_stats_set_retention($u,$choice,time());return sn_stats_report($u);
        });
    }
    if ($op==='settings') {
        $raw=$fields['settings']??null;
        if (!is_string($raw)||strlen($raw)>2048) throw new RadioAccountError('Preferencias no válidas.',400);
        $p=json_decode($raw,true);
        if (!is_array($p)||!is_bool($p['tracking']??null)) throw new RadioAccountError('Preferencias no válidas.',400);
        $order=sn_home_order($p['order']??null);$hidden=sn_home_order($p['hidden']??null);
        $order=array_values(array_unique(array_merge($order,SN_HOME_MODULES)));
        return radio_edit_listener(static function(array &$u)use($p,$order,$hidden):array {
            $h=&$u['home'];$h??=[];
            if (($h['tracking']??false)!==$p['tracking'] || !isset($h['epoch'])) { $h['epoch']=bin2hex(random_bytes(16));$h['tracking_changed']=time(); }
            $h['tracking']=$p['tracking'];$h['order']=$order;$h['hidden']=$hidden;$h['stats_layout_v2']=true;
            return sn_home_data($u);
        });
    }
    if ($op!=='record') throw new RadioAccountError('Operación no válida.',400);
    $raw=$fields['batch']??null;
    if (!is_string($raw)||strlen($raw)>18000) throw new RadioAccountError('Registro no válido.',400);
    $batch=json_decode($raw,true);
    if (!is_array($batch)||count($batch)>8||!array_is_list($batch)) throw new RadioAccountError('Registro no válido.',400);
    $clean=[];
    foreach ($batch as $r) {
        if (!is_array($r)||!is_string($r['event']??null)||!preg_match('/^[a-f0-9]{32}$/D',$r['event'])
            ||!in_array($r['kind']??null,['radio','podcast'],true)||!is_int($r['seconds']??null)||$r['seconds']<1||$r['seconds']>60
            ||!is_string($r['id']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D',$r['id'])) throw new RadioAccountError('Registro no válido.',400);
        if ($r['kind']==='podcast' && (!is_string($r['show']??null)||!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D',$r['show']))) throw new RadioAccountError('Podcast no válido.',400);
        $title=trim(is_string($r['title']??null)?$r['title']:'');
        $name=trim(is_string($r['name']??null)?$r['name']:'');
        preg_match('/^.{0,240}/us',$title,$titleMatch);preg_match('/^.{0,160}/us',$name,$nameMatch);
        $r['title']=$titleMatch[0]??'';$r['name']=$nameMatch[0]??'';
        $r['show']=$r['kind']==='podcast'?$r['show']:'';
        $r['page']=max(1,min(5000,(int)($r['page']??1)));
        $r['publishedAt']=is_int($r['publishedAt']??null)?$r['publishedAt']:null;
        if (!is_int($r['hour']??null)) unset($r['hour']);
        $clean[]=array_intersect_key($r,array_flip(['event','kind','seconds','id','show','title','name','page','publishedAt','hour']));
    }
    return radio_edit_listener(static function(array &$u)use($fields,$clean):array {
        $h=&$u['home'];$h??=[];
        if (empty($h['tracking'])||!is_string($fields['epoch']??null)||!hash_equals($h['epoch']??'',$fields['epoch'])) return sn_home_data($u);
        $now=time();$day=gmdate('Y-m-d',$now);$cut=gmdate('Y-m-d',$now-(SN_HOME_DAYS-1)*86400);
        sn_stats_archive($h,$now);
        $h['days']=array_filter($h['days']??[],static fn($k)=>$k >= $cut,ARRAY_FILTER_USE_KEY);
        $h['recent']=array_values(array_filter($h['recent']??[],static fn($r)=>($r['at']??0)>=$now-SN_HOME_DAYS*86400));
        $h['seen']=array_filter($h['seen']??[],static fn($at)=>$at>$now-7200);
        foreach ($clean as $r) {
            if(isset($h['seen'][$r['event']]))continue;
            $h['seen'][$r['event']]=$now;
            sn_stats_accept_hour($h,$r,$now);
            $d=&$h['days'][$day];$d??=['radio'=>0,'podcast'=>0,'stations'=>[]];
            $kind=$r['kind'];$d[$kind]=min(86400,(int)$d[$kind]+$r['seconds']);
            if($kind==='radio'&&(isset($d['stations'][$r['id']])||count($d['stations'])<100)) $d['stations'][$r['id']]=min(86400,($d['stations'][$r['id']]??0)+$r['seconds']);
            // New in dev4: preserve the per-podcast breakdown without changing older totals.
            if($kind==='podcast') {
                $d['podcasts']??=[];$d['podcast_names']??=[];
                if(isset($d['podcasts'][$r['show']])||count($d['podcasts'])<100) {
                    $d['podcasts'][$r['show']]=min(86400,($d['podcasts'][$r['show']]??0)+$r['seconds']);
                    if($r['name']!=='')$d['podcast_names'][$r['show']]=$r['name'];
                }
            }
            unset($d);
            $h['recent']=array_values(array_filter($h['recent'],static fn($old)=>$old['kind']!==$kind||$old['id']!==$r['id']||$old['show']!==$r['show']));
            unset($r['event'],$r['seconds'],$r['hour']);$r['at']=$now;array_unshift($h['recent'],$r);
        }
        $h['recent']=array_slice($h['recent'],0,50);$h['seen']=array_slice($h['seen'],-1000,null,true);
        return sn_home_data($u);
    });
}
