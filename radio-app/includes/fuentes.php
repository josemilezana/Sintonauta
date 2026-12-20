<?php
declare(strict_types=1);
require_once __DIR__.'/opml.php';

function sf_error(string $message='No se encontró un RSS público con episodios compatibles. Prueba con la URL directa.'):never {
    throw new RadioAccountError($message,422);
}
function sf_url(mixed $raw):string {
    if(!is_string($raw)||strlen($raw)>2048||str_contains($raw,'\\')) sf_error();
    $url=sn_opml_url(explode('#',trim($raw),2)[0]);
    if(!$url) sf_error('Introduce una URL pública HTTP o HTTPS válida.');
    return $url;
}
function sf_ivoox(string $url):string {
    if(in_array(parse_url($url,PHP_URL_HOST),['ivoox.com','www.ivoox.com','m.ivoox.com'],true)
        && preg_match('~_sq_f([1-9][0-9]{0,14})_(?:amp_)?[0-9]+\.html$~iD',parse_url($url,PHP_URL_PATH)??'',$m))
        return 'https://feeds.ivoox.com/feed_fg_f'.$m[1].'_filtro_1.xml';
    return $url;
}
function sf_absolute(string $base,string $href):string {
    $href=trim($href);
    if(!$href||$href[0]==='#')sf_error();
    $p=parse_url($base);
    if(str_starts_with($href,'//'))return sf_url($p['scheme'].':'.$href);
    if(parse_url($href,PHP_URL_SCHEME)!==null)return sf_url($href);
    $path=$p['path']??'/';
    if($href[0]==='?')$href=$path.$href;
    elseif($href[0]!=='/')$href=substr($path,0,strrpos($path,'/')+1).$href;
    return sf_url($p['scheme'].'://'.$p['host'].$href);
}
function sf_rss_candidates(string $html,string $base):array {
    if(strlen($html)>2000000||stripos($html,'<!ENTITY')!==false||str_contains($html,"\0"))sf_error();
    $dom=new DOMDocument();
    if(!@$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))sf_error();
    $b=$dom->getElementsByTagName('base')->item(0);
    if($b&&trim($b->getAttribute('href'))!=='')$base=sf_absolute($base,$b->getAttribute('href'));
    $result=[];
    foreach($dom->getElementsByTagName('link') as $link){
        if(!preg_match('/(?:^|\s)alternate(?:\s|$)/i',$link->getAttribute('rel'))
           ||strtolower(trim(explode(';',$link->getAttribute('type'))[0]))!=='application/rss+xml')continue;
        try{$url=sf_absolute($base,$link->getAttribute('href'));}catch(RadioAccountError $e){continue;}
        $result[$url]=radio_text($link->getAttribute('title'),180)?:'RSS '.(count($result)+1);
        if(count($result)>=20)break;
    }
    if(!$result)sf_error('La página no anuncia un RSS compatible. Prueba con la URL directa del feed.');
    return $result;
}
function sf_rss_quota():void {
    $id=radio_listener()['id']??'';
    if(!$id)throw new RadioAccountError('Se requiere una cuenta.',403);
    $dir=podcast_cache_dir();
    if(!is_dir($dir))@mkdir($dir,0700,true);
    $fp=@fopen($dir.'/sf-feedly-'.hash('sha256',(string)$id),'c+');
    if(!$fp||!flock($fp,LOCK_EX|LOCK_NB))throw new RadioAccountError('Espera unos segundos antes de buscar.',429);
    try{
        $times=array_values(array_filter(json_decode(stream_get_contents($fp),true)?:[],static fn($t)=>$t>time()-3600));
        if(count($times)>=20)throw new RadioAccountError('Se han alcanzado las 20 búsquedas por hora. Puedes pegar una URL.',429);
        $times[]=time();rewind($fp);ftruncate($fp,0);
        if(!fwrite($fp,json_encode($times)))throw new RadioAccountError('Búsqueda temporalmente no disponible.',503);
    }finally{fclose($fp);}
}
function sf_rss_list(array $rows,string $source,string $nonce):array {
    $feeds=[];$list=[];$owned=sf_owned();
    foreach($rows as $row){
        $url=$row['url'];$key=$url?hash('sha256',$url):'';
        $feeds[$key]=$url;
        $list[]=['key'=>$key,'name'=>$row['name'],'address'=>$url?parse_url($url,PHP_URL_HOST).(parse_url($url,PHP_URL_PATH)??''):'',
             'owned'=>$url&&isset($owned[hash('sha256',sn_opml_feed_key($url))])];
    }
    $batch=bin2hex(random_bytes(16));
    sf_store($nonce,['hash'=>$batch,'cache'=>['feeds'=>$feeds,'items'=>[],'source'=>$source,'expires'=>time()+600]]);
    return ['rssList'=>$list,'source'=>$source,'batch'=>$batch];
}
function sf_rss_search(string $query,string $nonce):array {
    if(getenv('SINTONAUTA_FEEDLY')==='0')throw new RadioAccountError('La búsqueda en Feedly está desactivada.',403);
    $query=trim($query);
    if(!preg_match('/^[^\p{C}]{2,80}$/uD',$query)||preg_match('~://|@|^www\.~i',$query))sf_error('Escribe un nombre público de 2 a 80 caracteres. Pega los enlaces en URL.');
    sf_rss_quota();
    try{
        $raw=podcast_index_feed_body('https://cloud.feedly.com/v3/search/feeds?query='.rawurlencode($query));
        if(strlen($raw)>2000000)throw new RuntimeException();
        $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data['results']??null)||($data['success']??true)===false)throw new RuntimeException();
        $rows=[];
        foreach($data['results'] as $r){
            $id=$r['feedId']??$r['id']??'';
            $url=is_string($id)&&str_starts_with($id,'feed/')?sn_opml_url(substr($id,5)):'';
            $rows[]=['name'=>radio_text((string)($r['title']??''),180)?:'Feed','url'=>$url];
        }
    }catch(Throwable $e){throw new RadioAccountError('Feedly no está disponible. Prueba la búsqueda web o pega un enlace.',503);}
    return sf_rss_list($rows,'Feedly',$nonce);
}

function sf_market(mixed $v):string {
    if(!in_array($v,['es', 'ar', 'cl', 'co', 'us', 'mx', 'pe', 'uy'],true))sf_error('País no disponible.');
    return $v;
}
function sf_rank_rows(array $feed,string $market,string $genre):array {
    if($genre!=='all'){
        if(!preg_match('~(?: de | en | in )'.preg_quote($genre,'~').'$~iD',trim($feed['title']['label']??'')))throw new RuntimeException('Unexpected category');
        $rows=$feed['entry']??[];
    }else{
        if(($feed['country']??'')!==$market)throw new RuntimeException('Unexpected country');
        $rows=$feed['results']??[];
    }
    $out=[];$pos=0;
    foreach(array_slice($rows,0,50) as $r){
        ++$pos;
        if($genre==='all'){
            $id=$r['id']??'';$title=$r['name']??'';$artist=$r['artistName']??'';
            $image=$r['artworkUrl100']??'';$category=$r['genres'][0]['name']??'';
        }else{
            $id=$r['id']['attributes']['im:id']??'';$title=$r['im:name']['label']??'';$artist=$r['im:artist']['label']??'';
            $image=$r['im:image'][2]['label']??$r['im:image'][0]['label']??'';
            $category=$r['category']['attributes']['label']??'';
        }
        if(!preg_match('/^[1-9][0-9]{0,15}$/D',(string)$id)||!trim($title))continue;
        $out[$id]??=['rank'=>$pos,'name'=>radio_text($title,180),'author'=>radio_text($artist,120),
            'genre'=>radio_text($category,80),'logo'=>rp_https($image)?$image:'',
            'url'=>'https://podcasts.apple.com/'.$market.'/podcast/id'.$id];
    }
    if(!$out)throw new RuntimeException('Empty chart');
    return array_values($out);
}
function sf_chart(string $market,string $key):array {
    $genres=['all'=>'all','1301'=>'Arts','1533'=>'Science','1309'=>'TV & Film','1303'=>'Comedy','1488'=>'True Crime','1545'=>'Sports','1321'=>'Business','1304'=>'Education','1483'=>'Fiction','1511'=>'Government','1487'=>'History','1305'=>'Kids & Family','1310'=>'Music','1489'=>'News','1502'=>'Leisure','1314'=>'Religion & Spirituality','1512'=>'Health & Fitness','1324'=>'Society & Culture','1318'=>'Technology'];
    if(!isset($genres[$key]))sf_error('Categoría no disponible.');
    $url=$key==='all'?'https://rss.marketingtools.apple.com/api/v2/'.$market.'/podcasts/top/50/podcasts.json':
        'https://itunes.apple.com/'.$market.'/rss/toppodcasts/limit=50/genre='.$key.'/json';
    $dir=podcast_cache_dir();
    if(!is_dir($dir))@mkdir($dir,0700,true);
    $fp=@fopen($dir.'/sf-v9-'.$market.'-'.$key.'.json','c+');
    if(!$fp||!flock($fp,LOCK_EX|LOCK_NB))throw new RadioAccountError('Se está actualizando la lista. Reintenta en unos segundos.',429);
    try{
        $cache=json_decode(stream_get_contents($fp),true);
        $age=time()-($cache['at']??0);
        if(!empty($cache['chart'])&&$age<21600)return $cache;
        sf_throttle();
        try{
            $data=json_decode(podcast_index_feed_body($url),true,32,JSON_THROW_ON_ERROR);
            $result=['chart'=>sf_rank_rows($data['feed'],$market,$genres[$key]),'at'=>time()];
            $json=json_encode($result,JSON_THROW_ON_ERROR);
            rewind($fp);ftruncate($fp,0);fwrite($fp,$json);fflush($fp);
            return $result;
        }catch(Throwable $e){
            if($age<86400&&!empty($cache['chart']))return $cache+['stale'=>true];
            throw new RadioAccountError('Apple no ha devuelto esta lista. Puedes seguir buscando por texto.',503);
        }
    }finally{fclose($fp);}
}

function sf_throttle(string $kind="charts"):void {
    $dir=podcast_cache_dir();
    if(!is_dir($dir))@mkdir($dir,0700,true);
    $fp=@fopen($dir.'/sf-apple-clock-'.$kind,'c+');
    if(!$fp||!flock($fp,LOCK_EX|LOCK_NB))throw new RadioAccountError('Apple ocupado. Reintenta en unos segundos.',429);
    try{
        if(microtime(true)-(float)stream_get_contents($fp)<($kind==='fyyd'?6:3.2))throw new RadioAccountError($kind==='fyyd'?'Espera seis segundos para consultar Fyyd otra vez.':'Espera cuatro segundos para consultar Apple otra vez.',429);
        rewind($fp);ftruncate($fp,0);fwrite($fp,(string)microtime(true));fflush($fp);
    }finally{fclose($fp);}
 }
function sf_apple(string $path):array {
    sf_throttle('search');
    try{
        $data=json_decode(podcast_index_feed_body('https://itunes.apple.com/'.$path),true,32);
        if(!is_array($data['results']??null))throw new RuntimeException();
        return $data['results'];
    }catch(RadioAccountError $e){throw $e;}
    catch(Throwable $e){throw new RadioAccountError('Apple no responde o ha limitado las consultas. Prueba más tarde.',503);}
}
function sf_plan(array $user,array $s):array {
    $catalog=podcast_user_catalog($user);
    $ids=$user['podcasts']??RADIO_DEFAULT_PODCASTS;
    $keys=array_map('sn_opml_feed_key',[$s['feed'],$s['resolved']]);
    foreach($ids as $id){
        foreach(['feed','resolved'] as $k){
            $url=$catalog[$id][$k]??'';
            if($url&&in_array(sn_opml_feed_key($url),$keys,true))throw new RadioAccountError('Ya estás suscrito a este RSS.',409);
        }
    }
    $plan=sn_opml_plan($user,['feeds'=>[$s],'total'=>1,'invalid'=>0],$catalog);
    if(!$plan['add'])sf_error('Este RSS no se puede añadir o ya está en tu biblioteca.');
    $id=array_key_first($plan['add']);
    if(!isset($catalog[$id]))$plan['add'][$id]=$s;
    if(function_exists('sn_pi_guard'))sn_pi_guard($catalog+$plan['add'],$ids,$id);
    return $plan;
}
function sf_owned():array{
    $u=radio_listener();$cat=podcast_user_catalog($u);$keys=[];
    foreach($u['podcasts']??RADIO_DEFAULT_PODCASTS as $id){
        $p=$cat[$id]??[];
        foreach(['feed','resolved'] as $k)if(!empty($p[$k]))$keys[hash('sha256',sn_opml_feed_key($p[$k]))]=true;
        if(!empty($p['appleId']))$keys['id'.$p['appleId']]=true;
    }
    foreach($_SESSION['sf9_cache']??[] as $batch){
        if($batch['expires']<time())continue;
        foreach($batch['items'] as $k=>$it)if(isset($keys[$k])&&$it['appleId'])$keys['id'.$it['appleId']]=true;
    }
    return $keys;
}

function sf_fyyd_parse(array $response):array {
    if(($response['status']??0)!==1||!is_array($response['data']??null))throw new RadioAccountError('Fyyd no ha podido completar la búsqueda.',503);
    $items=[];$feeds=[];
    foreach(array_slice($response['data'],0,20) as $r){
        if(!is_array($r)||!is_string($r['xmlURL']??null)||!is_string($r['title']??null))continue;
        $url=sn_opml_url($r['xmlURL']);
        $name=radio_text($r['title'],180);
        if(!$url||!$name)continue;
        $key=hash('sha256',sn_opml_feed_key($url));
        if(isset($feeds[$key]))continue;
        $feeds[$key]=$url;
        $date=substr((string)($r['lastpub']??''),0,10);
        $items[$key]=['key'=>$key,'name'=>$name,'appleId'=>'','author'=>radio_text((string)($r['author']??''),120),
            'cats'=>array_values(array_map('intval',array_filter((array)($r['categories']??[]),'is_numeric'))),
            'logo'=>rp_https($r['imgURL']??null)?$r['imgURL']:'','genre'=>'','language'=>radio_text((string)($r['language']??''),12),
            'count'=>max(0,(int)($r['episode_count']??0)),'date'=>preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)?$date:'',
            'host'=>parse_url($url,PHP_URL_HOST)];
    }
    return ['items'=>$items,'feeds'=>$feeds,'source'=>'Fyyd','expires'=>time()+600];
}

function sf_fyyd_guard():void {
    if(!defined('SF_FYYD_ENABLED')||SF_FYYD_ENABLED!==true)
        throw new RadioAccountError('Fyyd está en pruebas y las consultas externas están desactivadas.',403);
}

function sf_fy14_get(string $path):array {
    sf_fyyd_guard();
    sf_throttle('fyyd');
    try{
        $json=podcast_index_feed_body('https://api.fyyd.de/0.2/'.$path);
        if(strlen($json)>2000000)throw new RuntimeException();
        $r=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if(($r['status']??0)!==1||!is_array($r['data']??null))throw new RuntimeException();
        return $r;
    }catch(Throwable $e){throw new RadioAccountError('Fyyd no ha respondido correctamente. Prueba más tarde.',503);}
}
function sf_fy14_episode_feed(array $hit,string $key):string {
    sf_fyyd_guard();
    $id=$hit['programs'][$key]??0;
    if(!is_int($id)||$id<1)sf_error('Repite la búsqueda del episodio.');
    $row=sf_fy14_get('podcast?podcast_id='.$id)['data'];
    if((int)($row['id']??0)!==$id)sf_error();
    return sf_url($row['xmlURL']??null);
}
function sf_fy14_hot(string $lang):array {
    if(!in_array($lang,['de','ca','es','sv','nl','pl','it','pt','ru','fr','ar','fa','en'],true))sf_error('Idioma no disponible.');
    $dir=podcast_cache_dir();
    if(!is_dir($dir))@mkdir($dir,0700,true);
    $fp=@fopen($dir.'/sf-fy14-'.$lang.'.json','c+');
    if(!$fp||!flock($fp,LOCK_EX|LOCK_NB))throw new RadioAccountError('Se están actualizando los destacados. Prueba en unos segundos.',429);
    try{
        $hit=json_decode(stream_get_contents($fp),true);
        if(($hit['expires']??0)>time())return $hit;
        $hit=sf_fyyd_parse(sf_fy14_get('feature/podcast/hot?language='.$lang.'&count=20'));
        if($hit['items']){
            $hit['expires']=time()+86400;
            $json=json_encode($hit,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            rewind($fp);ftruncate($fp,0);fwrite($fp,$json);fflush($fp);
        }
        return $hit;
    }finally{fclose($fp);}
}
function sf_fyyd_search(string $term,string $nonce,string $op):array {
    sf_fyyd_guard();
    $q=trim($term);
    if(!preg_match('/^[^\p{C}]{2,80}$/uD',$q))sf_error('Escribe entre 2 y 80 caracteres.');
    $hash=hash('sha256','fy14:'.$op.':'.$q);
    $hit=$_SESSION['sf9_cache'][$hash]??[];
    if(($hit['expires']??0)<time()){
        if($op==='fyhot'){
            $hit=sf_fy14_hot($q);
            $hit['expires']=min($hit['expires'],time()+600);
        }elseif($op==='fyepisodes'){
            $hit=['items'=>[],'programs'=>[],'feeds'=>[],'source'=>'Fyyd','expires'=>time()+600];
            $rows=sf_fy14_get('search/episode?title='.rawurlencode($q).'&count=20')['data'];
            foreach(array_slice($rows,0,20) as $r){
                $id=(int)($r['id']??0);$pid=(int)($r['podcast_id']??0);
                if($id<1||$pid<1||empty($r['title']))continue;
                $key=hash('sha256','fyyd-episode:'.$id);
                $hit['programs'][$key]=$pid;
                $hit['items'][$key]=['key'=>$key,'appleId'=>'','name'=>radio_text((string)$r['title'],180),
                    'date'=>substr((string)($r['pubdate']??''),0,10),'seconds'=>max(0,(int)($r['duration']??0)),
                    'url'=>'https://fyyd.de/episode/'.$id];
            }
        }else $hit=sf_fyyd_parse(sf_fy14_get('search/podcast?count=20&title='.rawurlencode($q)));
    }
    $sub=sf_owned();$items=$hit['items'];
    foreach($items as $k=>&$it){
        $it['owned']=isset($sub[$k]);
        if(rp_ivoox_blocked(['feed'=>$hit['feeds'][$k]??''])||rp_ivoox_blocked(['feed'=>$it['logo']??'']))$it['logo']='';
    }
    unset($it);
    sf_store($nonce,['hash'=>$hash,'cache'=>$hit]);
    return ['batch'=>$hash,'items'=>array_values($items)];
}

function sf_request(array $f):array {
    $op=$f['operation']??'';
    $value=$f['value']??'';
    if(!is_string($value)||!in_array($op,['apple','preview','pick','confirm','chart','recent','fyyd','fyhot','fyepisodes','rsssearch'],true))sf_error();
    $fy=in_array($op,['fyyd','fyhot','fyepisodes'],true);if($fy)sf_fyyd_guard();
    $market=sf_market($f['market']??'es');
    if($op==='chart'){
        session_write_close();
        $out=sf_chart($market,$value);
        $owned=sf_owned();
        foreach($out['chart'] as &$row){
            $row['owned']=isset($owned[basename($row['url'])]);
        }
        unset($row);
        return $out;
    }
    $state=$_SESSION['sf']??[];
    if($op==='confirm'){
        if(($state['expires']??0)<time()||!hash_equals($state['token']??'-',$value))sf_error('Vuelve a consultar la ficha.');
        $s=$state['show'];
        if(($s['directory']??'')==='Fyyd')sf_fyyd_guard();
        rp_check_ivoox($s);
        unset($_SESSION['sf']);
        session_write_close();
        return radio_edit_listener(static function(array &$user)use($s):array{
            return sn_opml_apply($user,sf_plan($user,$s));
        });
    }
    if(microtime(true)-($_SESSION['sf_last']??0)<1)throw new RadioAccountError('Espera un segundo.',429);
    $_SESSION['sf_last']=microtime(true);
    $nonce=bin2hex(random_bytes(16));
    $_SESSION['sf']=['nonce'=>$nonce];
    session_write_close();
    try{
        if($op==='rsssearch')return sf_rss_search($value,$nonce);
        if($fy)return sf_fyyd_search($value,$nonce,$op);
        $origin='URL';
        if($op==='apple'||$op==='recent'){
            if($op==='apple'){
                $query=podcast_index_query($value);
                $attr=match($f['scope']??'any'){
                    'author'=>'&attribute=authorTerm','title'=>'&attribute=titleTerm',default=>''
                };
                $path='search?country='.strtoupper($market).'&media=podcast&entity=podcast&limit=50'.$attr.'&term='.rawurlencode($query);
            }else{
                $chart=sf_chart($market,$value);
                $ids=[];
                foreach($chart['chart'] as $entry)if(preg_match('~/id([0-9]+)$~D',$entry['url'],$m))$ids[]=$m[1];
                if(!$ids)sf_error('Lista no disponible.');
                $path='lookup?country='.strtoupper($market).'&id='.implode(',',$ids).'&entity=podcast&limit=50';
            }
            $hash=hash('sha256','categories11:'.$path);
            $hit=$_SESSION['sf9_cache'][$hash]??[];
            if(($hit['expires']??0)>time()){
                $items=$hit['items'];$feeds=$hit['feeds'];
            }else{
                $rows=sf_apple($path);
                $items=[];$feeds=[];
                foreach($rows as $r){
                    $url=sn_opml_url((string)($r['feedUrl']??''));
                    if(!$url||empty($r['collectionName']))continue;
                    $key=hash('sha256',sn_opml_feed_key($url));
                    if(isset($feeds[$key]))continue;
                    $feeds[$key]=$url;
                    $date=substr((string)($r['releaseDate']??''),0,10);
                    $id=(string)($r['collectionId']??'');
                    $items[$key]=['key'=>$key,'appleId'=>preg_match('/^[0-9]{1,16}$/D',$id)?$id:'',
                        'logo'=>rp_https($r['artworkUrl100']??null)?$r['artworkUrl100']:'',
                        'genreIds'=>array_values(array_map('strval',array_filter((array)($r['genreIds']??[]),'is_scalar'))),
                        'genre'=>radio_text((string)($r['primaryGenreName']??''),80),
                        'count'=>(int)($r['trackCount']??0),
                        'explicit'=>match($r['collectionExplicitness']??''){'explicit'=>'yes','cleaned','notExplicit'=>'no',default=>'unknown'},
                        'date'=>preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)?$date:'',
                        'name'=>radio_text($r['collectionName'],180),'author'=>radio_text($r['artistName']??'',120),'host'=>parse_url($url,PHP_URL_HOST)];
                }
            }
            $hit=['items'=>$items,'feeds'=>$feeds,'expires'=>$hit['expires']??0];
            if($hit['expires']<=time())$hit['expires']=time()+600;
            $sub=sf_owned();
            foreach($items as $k=>&$it)$it['owned']=isset($sub[$k]);
            unset($it);
            sf_store($nonce,['hash'=>$hash,'cache'=>$hit]);
            return ['batch'=>$hash,'items'=>array_values($items)];
        }
        if($op==='pick'){
            $hit=$_SESSION['sf9_cache'][$f['batch']??'']??[];
            if(($hit['expires']??0)<time()||(!isset($hit['programs'][$value])&&empty($hit['feeds'][$value])))sf_error('La vista ha caducado. Repite la búsqueda.');
            $url=isset($hit['programs'][$value])?sf_fy14_episode_feed($hit,$value):sf_url($hit['feeds'][$value]);$origin=$hit['source']??'Apple Podcasts';
            if($origin==='Fyyd')sf_fyyd_guard();
            $appleId=$hit['items'][$value]['appleId']??'';
        }else{
            $url=sf_url($value);
            if(parse_url($url,PHP_URL_HOST)==='podcasts.apple.com'){
                if(!preg_match('~/id([0-9]{1,16})/?$~D',parse_url($url,PHP_URL_PATH)??'',$m))sf_error();
                $country=preg_match('~^/([a-z]{2})/~i',parse_url($url,PHP_URL_PATH),$c)?strtoupper($c[1]):'ES';
                $rows=sf_apple('lookup?country='.$country.'&id='.$m[1].'&entity=podcast');
                if((string)($rows[0]['collectionId']??'')!==$m[1]||empty($rows[0]['feedUrl']))sf_error('Apple no indica un RSS público para este programa.');
                $appleId=$m[1];$url=sf_url($rows[0]['feedUrl']);$origin='Apple Podcasts';
            }
            $candidate=sf_ivoox($url);
            if($candidate!==$url){$origin='iVoox';$url=$candidate;}
        }
        $xml=podcast_index_feed_body($url,$via,$end);
        if(!preg_match('/<rss(?:\s|>)/i',$xml)){
            $candidates=sf_rss_candidates($xml,$end);
            if(count($candidates)>1){
                $rows=[];
                foreach($candidates as $address=>$title)$rows[]=['name'=>$title,'url'=>$address];
                return sf_rss_list($rows,'Web',$nonce);
            }
            $url=array_key_first($candidates);$origin=$origin==='URL'?'Web':$origin;
            $xml=podcast_index_feed_body($url,$via,$end);
        }
        if(str_contains($xml,"\0")||preg_match('/<!DOCTYPE|<!ENTITY/i',$xml))sf_error();
        $s=['feed'=>$url,'resolved'=>$end,'directory'=>$origin,'provider'=>'podcastindex','opmlImported'=>true,
            'id'=>'pi-'.hash('sha256',sn_opml_feed_key($url)),'short'=>'RSS','color'=>'#36594b','name'=>'RSS',
            'description'=>'','logo'=>'assets/icon-192.png','web'=>$url,'meta'=>['host'=>$via?'iVoox':parse_url($end,PHP_URL_HOST)]];
        if(!empty($appleId))$s['appleId']=$appleId;
        $data=podcast_parse($xml,$s);
        if(!array_filter(array_column($data['episodes'],'url')))sf_error();
        $s=$data['show'];
        rp_check_ivoox($s);
        $channel=(@simplexml_load_string($xml,SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOCDATA))->channel;
        if(!trim((string)$channel->title))sf_error();
        $itunes=$channel->children('http://www.itunes.com/dtds/podcast-1.0.dtd');
        $s['author']=radio_text(podcast_text((string)$itunes->author?:(string)$channel->author),160);
        sf_plan(radio_listener(),$s);
        $token=bin2hex(random_bytes(24));
        sf_store($nonce,['show'=>$s,'token'=>$token]);
        return ['show'=>$s,'token'=>$token,'count'=>count($data['episodes']),'date'=>max(array_column($data['episodes'],'date'))];
    }catch(RadioAccountError $e){throw $e;}
    catch(Throwable $e){sf_error();}
}
function sf_store(string $nonce,array $data):void {
    if(!session_start(['use_cookies'=>0,'cache_limiter'=>''])||($_SESSION['sf']['nonce']??'')!==$nonce)sf_error('Consulta caducada. Repite la búsqueda.');
    if(isset($data['cache'])){
        $list=array_filter($_SESSION['sf9_cache']??[],static fn($r)=>$r['expires']>time());
        unset($list[$data['hash']]);
        $list[$data['hash']]=$data['cache'];
        $_SESSION['sf9_cache']=array_slice($list,-3,null,true);
        $data=[];
    }
    $_SESSION['sf']=$data+['expires'=>time()+600];
    session_write_close();
}
