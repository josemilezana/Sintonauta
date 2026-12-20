<?php
declare(strict_types=1);
// Keep legacy PI identifiers intact. Store only digests of observed RSS URLs.
function sn_pi_key(string $url):string {
    $url=podcast_index_feed_url($url);
    return $url===''?'':hash('sha256',podcast_index_feed_key($url));
}
function sn_pi_observe(string $start,string $end):void {
    $a=sn_pi_key($start);$b=sn_pi_key($end);
    if(!$a||!$b||rp_ivoox_host($start)!==rp_ivoox_host($end))return;
    $dir=podcast_cache_dir();
    if(is_dir($dir))@file_put_contents($dir.'/pi-ok-'.$a,$b,LOCK_EX);
}
function sn_pi_aliases():array {
    static $aliases;
    if(isset($aliases))return $aliases;
    $aliases=[];
    foreach(glob(podcast_cache_dir().'/pi-ok-*')?:[] as $p){
        if(is_link($p)||!is_file($p)||filemtime($p)<time()-604800||filesize($p)!==64)continue;
        $a=substr($p,-64);$b=(string)@file_get_contents($p);
        if(ctype_xdigit($a.$b)&&strlen($b)===64)$aliases[$a]=$b;
    }
    return $aliases;
}
function sn_pi_guard(array $catalog,array $ids,string $id):void {
    if(!isset($catalog[$id]['feed'])||in_array($id,$ids,true))return;
    $a=sn_pi_key($catalog[$id]['feed']);if(!$a)return;
    $map=sn_pi_aliases();
    foreach($ids as $other){
        $b=sn_pi_key($catalog[$other]['feed']??'');
        if($b!==''&&($a===$b||($map[$a]??$a)===($map[$b]??$b)))
            throw new RadioAccountError('Ya estás suscrito a este RSS.',409);
    }
}
function sn_pi_attach(PDO $db,array &$info):bool {
    $path=$db->query('PRAGMA database_list')->fetch()['file'].'.snpi';
    if(!is_file($path)||is_link($path))return false;
    $db->exec('ATTACH DATABASE '.$db->quote($path).' AS snpi');
    $meta=$db->query('SELECT * FROM snpi.meta')->fetch();
    if(!$meta||$meta['edition']!==$info['build_id'])return false;
    $info['build_id'].=':'.$meta['rev'];
    $info['official']-=(int)$meta['off'];
    $info['total']-=(int)$meta['n'];
    $info['options']=$meta['opts'];
    $info['snpi']=true;
    return true;
}
