<?php
declare(strict_types=1);
require_once __DIR__.'/podcasts.php';

function radio_podcast_library(string $userId, callable $update): mixed
{
    if (!empty($GLOBALS['guest'])) {
        return radio_guest_change(static function(array &$session) use ($userId,$update): mixed {
            $listener=$session['listener'];
            if ($listener['id']!==$userId) throw new RadioAccountError('La sesión ha cambiado.',401);
            $state=$session['podcast_library'] ?? ['lists'=>[], 'news'=>[], 'favorites'=>[]];
            $result=$update($state,$listener);
            $session['podcast_library']=$state;
            return $result;
        });
    }
    $dir = dirname(RADIO_ACCOUNTS_FILE);
    $base = $dir.'/podcasts-'.$userId;
    $lock = @fopen($base.'.lock', 'c');
    if (!$lock) throw new RadioAccountError('No se pudo abrir tu colección de podcasts.',503);
    try {
        if (!flock($lock, LOCK_EX)) throw new RadioAccountError('Reintenta el cambio en tu colección.',503);
        $user = radio_listener();
        if ($user['id'] !== $userId) throw new RadioAccountError('La sesión ha cambiado.',401);
        $state = ['lists'=>[], 'news'=>[]];
        if (is_file($base.'.php')) {
            $raw = @file_get_contents($base.'.php');
            $state = is_string($raw) && str_starts_with($raw,RADIO_PRIVATE_PREFIX)
                ? json_decode(substr($raw,strlen(RADIO_PRIVATE_PREFIX)),true) : null;
            if (!is_array($state['lists'] ?? null) || !is_array($state['news'] ?? null))
                throw new RadioAccountError('No se pudo leer tu colección de podcasts.',503);
        }
        $old = $state;
        $result = $update($state,$user);
        if ($old !== $state && !radio_write_file($base.'.php',RADIO_PRIVATE_PREFIX.json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)))
            throw new RadioAccountError('No se guardó el cambio. Comprueba el espacio de datos-radio.',503);
        return $result;
    } finally { fclose($lock); }
}

function radio_subscribed(array $user, mixed $showId): array
{
    $ids = $user['podcasts'] ?? RADIO_DEFAULT_PODCASTS;
    if (!is_string($showId) || !in_array($showId,$ids,true))
        throw new RadioAccountError('Este podcast ya no está en tu colección.',404);
    $show = podcast_builtins()[$showId] ?? $user['podcast_index'][$showId] ?? podcast_catalog()[$showId] ?? null;
    if (!$show) throw new RadioAccountError('Podcast desconocido.',404);
    return $show;
}

function radio_playlist_episode(array $show, array $fields, bool $audio=true): array
{
    $page = filter_var($fields['page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5000]]);
    $id = $fields['episode'] ?? null;
    if (!$page || !is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) throw new RadioAccountError('Episodio inválido.',400);
    $feed = $show['id']==='mrr-radio' ? mrr_page($show,$page) : podcast_ivoox_labels(podcast_load($show),$show);
    foreach ($feed['episodes'] as $episode) {
        if ($episode['id'] !== $id) continue;
        if(sn_banned($show,$episode))sn_fail('Contenido suspendido.',403);
        if ($audio && (!$episode['url'] || $episode['restricted'])) throw new RadioAccountError('El editor no ofrece este audio en Sintonauta.',409);
        $item = array_intersect_key($episode,array_flip(['id','title','url','image','web','duration','date','publishedAt','preview','originals','description','restricted','sourceAudioUrl','sourceAudioTarget']));
        $item['title'] = radio_text($item['title'],360);
        $item['description']=radio_text($episode['description'] ?? '',900);
        $item['page'] = $page;
        $item['show'] = array_intersect_key($feed['show'],array_flip(['id','name','short','logo','color','web','feed','provider','description','opmlImported']));
        if (rp_ivoox_show($show) || rp_ivoox_show($feed['show'])) $item['show']['meta']['host']='iVoox';
        return $item;
    }
    throw new RadioAccountError('El episodio ya no figura en esta página del podcast. Actualiza el listado.',404);
}

// A saved episode can still be played or copied after unsubscribing from its show.
function radio_saved_podcast(array $state, string $showId): array
{
    $episodes=[];
    foreach ($state['favorites'] ?? [] as $episode) {
        if ($episode['show']['id'] === $showId) $episodes[$episode['id']]=$episode;
    }
    foreach ($state['lists'] as $list) {
        foreach ($list['episodes'] as $episode) {
            if ($episode['show']['id'] === $showId) $episodes[$episode['id']]=$episode;
        }
    }
    return $episodes;
}

// A local download keeps its verified episode details even after the feed or subscription disappears.
function radio_download_details(array $user,array $fields): ?array
{
    $record=$fields['download_record'] ?? null;
    $signature=$fields['download_signature'] ?? null;
    if (!is_string($record) || strlen($record)>32768 || !is_string($signature) || empty($user['download_key'])
        || !hash_equals(hash_hmac('sha256',$record,$user['download_key']),$signature)) return null;
    $episode=json_decode($record,true);
    return ($episode['id'] ?? null)===($fields['episode'] ?? '') && ($episode['show']['id'] ?? null)===($fields['show'] ?? '') ? $episode : null;
}

function radio_download_reference(array $fields): array
{
    $user=radio_listener();
    $item=radio_library_item($user,$fields);
    $show=$item['show']??[];
    $stored=$user['podcast_index'][$show['id']??'']??[];
    if (rp_ivoox_show($show) || rp_ivoox_show($stored) || rp_ivoox_host($item['url']??'')) {
        throw new RadioAccountError('Los episodios de iVoox solo se pueden escuchar con conexión.',403);
    }
    if(!sn_audio($show+$stored,$item))sn_fail('Sin autorización de descarga para esta fuente.',403);
    $key=radio_edit_listener(static function(array &$user): string {return $user['download_key'] ??= bin2hex(random_bytes(32));});
    $json=json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return ['download_record'=>$json,'download_signature'=>hash_hmac('sha256',$json,$key)];
}

function radio_library_item(array $user,array $fields,bool $audio=true): array
{
    $show=$fields['show'] ?? null;
    $id=$fields['episode'] ?? null;
    if (!is_string($show) || !is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) throw new RadioAccountError('Episodio inválido.',400);
    $item=radio_podcast_library($user['id'],static fn(array &$state): ?array => radio_saved_podcast($state,$show)[$id] ?? null);
    $item ??= radio_download_details($user,$fields);
    if (!$item) return radio_playlist_episode(radio_subscribed($user,$show),$fields,$audio);
    if(sn_banned($item['show']??[],$item))sn_fail('Contenido suspendido.',403);
    if ($audio && (empty($item['url']) || !empty($item['restricted']))) throw new RadioAccountError('Este episodio solo se ofrece en la web del editor.',409);
    return $item;
}

function radio_favorites(array $fields): array
{
    $user=radio_listener();
    $op=$fields['operation'] ?? 'read';
    $id=$fields['episode'] ?? '';
    if (!in_array($op,['read','add','remove'],true) || !is_string($id)) throw new RadioAccountError('Operación de favoritos inválida.',400);
    $item=$op==='add' ? radio_library_item($user,$fields,false) : null;
    return radio_podcast_library($user['id'],static function(array &$state,array $listener) use ($op,$id,$item,$fields): array {
        $items=$state['favorites'] ?? [];
        if ($op==='add' && !isset($items[$id])) {
            $show=$item['show']['id'];
            if (!in_array($show,$listener['podcasts'] ?? RADIO_DEFAULT_PODCASTS,true) && !isset(radio_saved_podcast($state,$show)[$id]) && !radio_download_details($listener,$fields))
                throw new RadioAccountError('El episodio ya no está en tu colección.',404);
            $items=[$id=>$item]+$items;
        }
        if ($op==='remove') unset($items[$id]);
        if ($items!==($state['favorites'] ?? [])) {
            $state['favorites']=$items;
            $state['favoritesRevision']=($state['favoritesRevision'] ?? 0)+1;
        }
        return ['favorites'=>array_map('sn_saved',array_values($items)),'revision'=>$state['favoritesRevision'] ?? 0];
    });
}

function radio_playlists(array $fields): array
{
    $user = radio_listener();
    $op = $fields['operation'] ?? 'read';
    $listId = $fields['list'] ?? '';
    if (!is_string($listId)) throw new RadioAccountError('Lista inválida.',400);
    $adding=in_array($op,['add','create_add','queue_add'],true);
    $showId=$fields['show'] ?? '';
    $episodeId=$fields['episode'] ?? '';
    $item=$adding ? radio_library_item($user,$fields) : null;
    return radio_podcast_library($user['id'],static function(array &$state, array $user) use ($op,$fields,$listId,$adding,$showId,$episodeId,$item): array {
        if ($adding && (!$item || !in_array($showId,$user['podcasts'] ?? RADIO_DEFAULT_PODCASTS,true))) {
            $item=radio_saved_podcast($state,$showId)[$episodeId] ?? radio_download_details($user,$fields);
            if (!$item) throw new RadioAccountError('El episodio ya no está en tus podcasts ni en tus listas.',404);
        }
        $lists = &$state['lists'];
        if(in_array($op,['queue_read','queue_add'],true)){
            $queueId=null;
            foreach($lists as $k=>$l)if(!empty($l['queue'])){$queueId=$k;break;}
            if($queueId===null){
                $queueId=bin2hex(random_bytes(12));
                $lists[$queueId]=['id'=>$queueId,'name'=>'Escuchar después','ordered'=>true,'queue'=>true,'episodes'=>[]];
            }
            $listId=$queueId;$op=$op==='queue_add'?'add':'read';
        }
        foreach ($lists as &$oldList) {
            if (isset($oldList['ordered'])) continue;
            // Until 0.6.1 the player sorted saved tracks by publication date.
            $stamp=static fn(array $e): int => $e['publishedAt'] ?? (strtotime($e['date'] ?? '') ?: PHP_INT_MAX);
            uasort($oldList['episodes'],static fn($a,$b)=>$stamp($a)<=>$stamp($b));
            $oldList['ordered']=true;
        }
        unset($oldList);
        if (!in_array($op,['create','create_add','read'],true) && !isset($lists[$listId]))
            throw new RadioAccountError('Esta lista ya no existe.',404);
        switch ($op) {
            case 'read': break;
            case 'create':
            case 'create_add':
                $name = $fields['name'] ?? '';
                if (!is_string($name) || !preg_match('/^.{1,80}$/usD', $name=trim($name)))
                    throw new RadioAccountError('Escribe un nombre de entre 1 y 80 caracteres.',400);
                foreach ($lists as $list) if (preg_match('/^'.preg_quote($name,'/').'$/iuD',$list['name']))
                    throw new RadioAccountError('Ya tienes una lista con ese nombre.',409);
                $listId=bin2hex(random_bytes(12));
                $lists[$listId]=['id'=>$listId,'name'=>$name,'ordered'=>true,'episodes'=>$item ? [$item['id']=>$item] : []];
                break;
            case 'delete': unset($lists[$listId]); break;
            case 'clear_queue':
                if(empty($lists[$listId]['queue']))throw new RadioAccountError('No es una cola de escucha.',400);
                $lists[$listId]['episodes']=[];break;
            case 'add':
                if(!empty($lists[$listId]['queue'])){
                    if(empty($item['url'])||!empty($item['restricted'])||sn_banned($item['show']??[],$item)||rp_ivoox_blocked($item['show']??[])||(rp_ivoox_host($item['url'])&&($GLOBALS['rpChoice']??'')!=='allow'))
                        throw new RadioAccountError('Este episodio no está disponible con tus permisos.',403);
                    if(!isset($lists[$listId]['episodes'][$item['id']])&&count($lists[$listId]['episodes'])>=500)
                        throw new RadioAccountError('La cola admite hasta 500 episodios. Quita alguno.',409);
                }
                $lists[$listId]['episodes'][$item['id']]=$item;
                break;
            case 'move':
                $anchor=$fields['anchor'] ?? null;
                $side=$fields['side'] ?? null;
                $entries=&$lists[$listId]['episodes'];
                if (!is_string($episodeId) || !is_string($anchor) || $anchor===$episodeId || !in_array($side,['before','after'],true))
                    throw new RadioAccountError('Destino de ordenación inválido.',400);
                if (!isset($entries[$episodeId],$entries[$anchor])) throw new RadioAccountError('La lista ha cambiado. Vuelve a abrirla.',409);
                $moving=$entries[$episodeId]; unset($entries[$episodeId]);
                $at=array_search($anchor,array_keys($entries),true)+($side==='after' ? 1 : 0);
                $entries=array_slice($entries,0,$at,true)+[$episodeId=>$moving]+array_slice($entries,$at,null,true);
                break;
            case 'remove':
                if (!is_string($fields['episode'] ?? null)) throw new RadioAccountError('Episodio inválido.',400);
                unset($lists[$listId]['episodes'][$fields['episode']]);
                break;
            default: throw new RadioAccountError('Operación de lista desconocida.',400);
        }
        $out=[];
        foreach ($lists as $list) {
            $list['episodes']=array_map('sn_saved',array_values($list['episodes']));
            $out[]=$list;
        }
        return ['lists'=>$out,'list'=>$listId];
    });
}

function radio_news_count(array $news, bool $deferred=false): array
{
    return ['count'=>count($news['unread']),'revision'=>$news['revision'],'deferred'=>$deferred];
}

function radio_news_snapshot(array $show, array $previous, bool $opened): ?array
{
    $archive=$show['id']==='mrr-radio';
    $feed=$archive ? mrr_page($show,1,60) : podcast_load($show,60);
    if ($feed['stale'] ?? false) return null;
    if (!$archive || $opened || (empty($previous['initialized']) && $previous['token']==='original')) return $feed;

    // Un intervalo largo puede contener más novedades que las diez entradas de una página MRR.
    $known=array_fill_keys($previous['ids'],true);
    $cutoff=min($previous['since'],$previous['latestPublishedAt'] ?? $previous['since']);
    $batch=$feed; $page=1; $heads=[];
    while (!empty($batch['has_more']) && !empty($batch['episodes']) && $page<5000) {
        if (!$known && !array_filter(array_column($batch['episodes'],'publishedAt'),'is_int')) break;
        foreach ($batch['episodes'] as $entry) {
            if (isset($known[$entry['id']]) || (isset($entry['publishedAt']) && $entry['publishedAt']<$cutoff)) return $feed;
        }
        $head=$batch['episodes'][0]['id'];
        if (isset($heads[$head])) break;
        $heads[$head]=true;
        $batch=mrr_page($show,++$page,60);
        if ($batch['stale'] ?? false) return null;
        $feed['episodes']=array_merge($feed['episodes'],$batch['episodes']);
    }
    return $feed;
}

function radio_podcast_news(array $fields): array
{
    $user=radio_listener();
    $show=radio_subscribed($user,$fields['show'] ?? null);
    $id=$show['id'];
    if (sn_banned($show)||rp_ivoox_blocked($show)) return ['blocked'=>true];
    $operation=$fields['operation'] ?? 'check';
    if (!in_array($operation,['check','opened'],true)) throw new RadioAccountError('Operación desconocida.',400);
    $opened=$operation==='opened';
    $previous=radio_podcast_library($user['id'],static function(array &$state,array $actor) use ($id): array {
        radio_subscribed($actor,$id);
        $start=$actor['subscription_start'][$id] ?? ['token'=>'original','at'=>0];
        if (($state['news'][$id]['token'] ?? null)!==$start['token']) {
            $state['news'][$id]=['token'=>$start['token'],'since'=>$start['at'] ?: time(),'ids'=>[]];
        }
        $news=&$state['news'][$id];
        $news['revision'] ??= 0;
        $news['reads'] ??= 0;
        if (!isset($news['unread'])) {
            // La v0.6.0 conservaba el identificador de una única novedad pendiente.
            $legacy=$news['pending']['id'] ?? null;
            $news['unread']=$legacy ? [$legacy=>true] : [];
            if (!empty($news['initialized']) && count($news['ids'])>=100) $news['legacyWindow']=true;
            unset($news['pending']);
        }
        return $news;
    });
    try { $feed=radio_news_snapshot($show,$previous,$opened); }
    catch (Throwable $err) { $feed=null; }

    return radio_podcast_library($user['id'],static function(array &$state,array $actor) use ($id,$previous,$feed,$opened): array {
        radio_subscribed($actor,$id);
        $news=&$state['news'][$id];
        $start=$actor['subscription_start'][$id] ?? ['token'=>'original','at'=>0];
        if ($start['token']!==$previous['token'] || $news['token']!==$previous['token'])
            return ['count'=>0,'revision'=>0,'deferred'=>true];

        // Una consulta anterior a la apertura en otro dispositivo no debe reactivar el contador.
        if (!$opened && $news['reads']!==$previous['reads']) return radio_news_count($news);
        $oldCount=count($news['unread']);
        if ($feed!==null && $feed['fetched']>=($news['fetched'] ?? 0)) {
            $now=time(); $known=array_fill_keys($news['ids'],true);
            $head=[]; $beforeKnown=true; $latestDate=null;
            foreach ($feed['episodes'] as $entry) {
                $date=$entry['publishedAt'] ?? null;
                if ($date!==null && $date>$now) continue;
                $eid=$entry['id'];
                if (isset($head[$eid])) continue;
                $head[$eid]=true;
                if ($date!==null && ($latestDate===null || $date>$latestDate)) $latestDate=$date;
                if (isset($known[$eid])) { $beforeKnown=false; continue; }
                // La v0.6.0 solo registraba los primeros cien identificadores.
                if (!$beforeKnown && !empty($news['legacyWindow']) && $date!==null && $date<=$news['since']) continue;
                $ahead=$beforeKnown && !empty($news['initialized']);
                $new=$date===null ? $ahead : ($date >= $news['since'] || ($ahead && isset($news['latestPublishedAt']) && $date>=$news['latestPublishedAt']));
                if (!$opened && $new && (!empty($news['initialized']) || $start['at']>0 || ($date!==null && $date>$news['since'])))
                    $news['unread'][$eid]=true;
            }
            $news['ids']=array_keys($head);
            unset($news['legacyWindow']);
            $news['latestPublishedAt']=$latestDate;
            $news['initialized']=true; $news['fetched']=$feed['fetched'];
            $news['since']=max($news['since'],min($feed['fetched'],$now));
        }
        if ($opened) {
            $news['unread']=[];
            $news['reads']++;
        }
        if ($opened || count($news['unread'])!==$oldCount) $news['revision']++;
        $out=radio_news_count($news,$feed===null);
        $source=$feed['show']??null;
        if($source && ($source['id']??'')===$id && !sn_banned($source) && !rp_ivoox_blocked($source)){
            $urls=array_merge([$source['logo']??''],$source['coverAlternates']??[]);
            $out['covers']=array_values(array_filter($urls,static fn($u)=>is_string($u)&&$u!==''&&$u!=='assets/icon-192.png'));
            $out['ivoox']=rp_ivoox_show($source);
        }
        return $out;
    });
}
