<?php
declare(strict_types=1);
// Personal organization and listening state. No external service or new data store.
const SN_EPISODE_LIMIT=4000;
function sn_pt_prune(array &$u): void {
    if (!is_array($u['episode_states']??null)) return;
    $before=$u['episode_states'];
    $cutoff=(time()-30*86400)*1000;
    $u['episode_states']=array_filter($before,static fn($r)=>is_array($r)&&(!empty($r['manual'])||($r['at']??0)>=$cutoff));
    foreach($u['episode_states'] as &$row)if(isset($row['progress'])&&($row['progress']['at']??0)<$cutoff)unset($row['progress']);unset($row);
    if(count($u['episode_states'])>SN_EPISODE_LIMIT){
        uasort($u['episode_states'],static fn($a,$b)=>[!empty($b['manual']),$b['at']??0]<=>[!empty($a['manual']),$a['at']??0]);
        $u['episode_states']=array_slice($u['episode_states'],0,SN_EPISODE_LIMIT,true);
    }
    if($before!==$u['episode_states'])$u['episode_state_revision']=($u['episode_state_revision']??0)+1;
}
function sn_pt_snapshot(array $u): array {
    sn_pt_prune($u);
    $folders=$u['podcast_folders']??[];
    $sub=array_fill_keys($u['podcasts']??RADIO_DEFAULT_PODCASTS,true);
    $assign=array_filter($u['podcast_folder_members']??[],static fn($folder,$id)=>isset($sub[$id],$folders[$folder]),ARRAY_FILTER_USE_BOTH);
    return ['folders'=>(object)$folders,'members'=>(object)$assign,'folderRevision'=>$u['podcast_folder_revision']??0,
        'states'=>(object)array_map(static fn($r)=>$r['state'],$u['episode_states']??[]),'progress'=>(object)array_map(static fn($r)=>$r['progress'],array_filter($u['episode_states']??[],static fn($r)=>isset($r['progress']))),'revision'=>$u['episode_state_revision']??0];
}
function sn_pt_clear(array &$u): void {
    unset($u['episode_states']);$u['episode_state_revision']=($u['episode_state_revision']??0)+1;
}
function sn_pt_record(array &$u,array $mark): ?array {
    if(empty($u['home']['tracking'])||($mark['updated']??0)<=($u['history_cleared']??0)||($mark['updated']??0)<(int)($u['home']['tracking_changed']??0)*1000)return null;
    sn_pt_prune($u);
    $id=$mark['episode'];$old=$u['episode_states'][$id]??[];
    if(max($old['at']??0,$old['progress']['at']??0)>=$mark['updated'])return null;
    $preview=($mark['preview']??false)===true;$finished=$mark['finished']===true;
    $duration=is_int($mark['duration']??null)&&$mark['duration']>0&&$mark['duration']<=31536000?$mark['duration']:null;
    $position=max(0,min(31536000,(int)$mark['position']));
    if($finished&&$duration!==null)$position=$duration;
    if($duration!==null)$position=min($position,$duration);
    $state=$finished?($preview?'partial':'done'):($position>0?'partial':null);
    if($state===null&&!$old)return null;
    $row=$old?:['state'=>$state,'at'=>$mark['updated'],'manual'=>false];
    if(empty($row['manual'])&&($row['state']??'')!=='done'&&$state!==null)$row['state']=$state;
    if(empty($row['manual']))$row['at']=$mark['updated'];
    $row['progress']=['position'=>$position,'duration'=>$duration,'preview'=>$preview,'finished'=>$finished,'at'=>$mark['updated']];
    $u['episode_states'][$id]=$row;
    $u['episode_state_revision']=($u['episode_state_revision']??0)+1;
    sn_pt_prune($u);
    return ['id'=>$id,'state'=>$u['episode_states'][$id]['state']??null,'progress'=>$u['episode_states'][$id]['progress']??null,'revision'=>$u['episode_state_revision']];
}
function sn_pt_name(mixed $value): string {
    if(!is_string($value)||!preg_match('/^.{1,60}$/usD',$name=trim($value))||preg_match('/[\x00-\x1f\x7f]/',$name))throw new RadioAccountError('Escribe un nombre de 1 a 60 caracteres.',400);
    return $name;
}
function sn_pt_action(array $fields): array {
    // As with playlists/favorites, do not hold the PHP session during RSS resolution.
    if(session_status()===PHP_SESSION_ACTIVE && empty($GLOBALS['guest']))session_write_close();
    $op=$fields['operation']??'read';
    if($op==='read')return radio_edit_listener(static function(array &$u):array{sn_pt_prune($u);return sn_pt_snapshot($u);});
    if($op==='state'){
        $status=$fields['state']??null;$id=$fields['episode']??null;
        if(!in_array($status,['unheard','partial','done','auto'],true)||!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id))throw new RadioAccountError('Estado de episodio no válido.',400);
        require_once __DIR__.'/podcast-library.php';
        // Resolve via the same authorized subscribed/saved/download reference as Favorites.
        $listener=radio_listener();$ep=radio_library_item($listener,$fields,false);
        if(sn_banned($ep['show']??[],$ep)||rp_ivoox_blocked($ep['show']??[])||(rp_ivoox_host($ep['url']??'')&&($GLOBALS['rpChoice']??'')!=='allow'))throw new RadioAccountError('Contenido restringido.',403);
        return radio_edit_listener(static function(array &$u)use($status,$id,$listener):array{
            if($u['id']!==$listener['id'])throw new RadioAccountError('La sesión ha cambiado.',401);
            sn_pt_prune($u);
            if($status==='auto')unset($u['episode_states'][$id]);
            else {
                if(!isset($u['episode_states'][$id])&&count(array_filter($u['episode_states']??[],static fn($r)=>!empty($r['manual'])))>=SN_EPISODE_LIMIT)throw new RadioAccountError('Límite de estados manuales alcanzado. Elimina alguno antes de añadir otro.',409);
                $old=$u['episode_states'][$id]??[];
                $u['episode_states'][$id]=['state'=>$status,'at'=>(int)(microtime(true)*1000),'manual'=>true]+array_intersect_key($old,['progress'=>true]);
            }
            $u['episode_state_revision']=($u['episode_state_revision']??0)+1;sn_pt_prune($u);return sn_pt_snapshot($u);
        });
    }
    if(!in_array($op,['folder_create','folder_rename','folder_delete','folder_assign'],true))throw new RadioAccountError('Operación no válida.',400);
    return radio_edit_listener(static function(array &$u)use($fields,$op):array{
        $u['podcast_folders']??=[];$u['podcast_folder_members']??=[];
        $folders=&$u['podcast_folders'];$members=&$u['podcast_folder_members'];
        $id=$fields['folder']??'';if(!is_string($id))throw new RadioAccountError('Carpeta no válida.',400);
        $subs=array_fill_keys($u['podcasts']??RADIO_DEFAULT_PODCASTS,true);
        $members=array_filter($members,static fn($folder,$show)=>isset($subs[$show],$folders[$folder]),ARRAY_FILTER_USE_BOTH);
        if($op==='folder_create'||$op==='folder_rename'){
            $name=sn_pt_name($fields['name']??null);
            if($op==='folder_rename'&&!isset($folders[$id]))throw new RadioAccountError('Carpeta inexistente.',404);
            foreach($folders as $k=>$label)if($k!==$id&&preg_match('/^'.preg_quote($name,'/').'$/iuD',$label))throw new RadioAccountError('Ya tienes una carpeta con ese nombre.',409);
            if($op==='folder_create'){
                if(count($folders)>=50)throw new RadioAccountError('Máximo de 50 carpetas.',409);
                $id=bin2hex(random_bytes(12));
            }
            $folders[$id]=$name;
        }elseif($op==='folder_delete'){
            if(!isset($folders[$id]))throw new RadioAccountError('Carpeta inexistente.',404);
            unset($folders[$id]);$members=array_filter($members,static fn($value)=>$value!==$id);
        }else{
            $show=$fields['show']??null;
            if(!is_string($show)||!isset($subs[$show]))throw new RadioAccountError('Podcast no suscrito.',404);
            if($id==='')unset($members[$show]);
            elseif(isset($folders[$id]))$members[$show]=$id;
            else throw new RadioAccountError('Carpeta inexistente.',404);
        }
        $u['podcast_folder_revision']=($u['podcast_folder_revision']??0)+1;return sn_pt_snapshot($u);
    });
}
