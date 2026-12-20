<?php
declare(strict_types=1);

const PI_ORDERS = ['relevance','newest','oldestLast','most','least','az','za','newShows','veteran'];
const PI_COLLECTIONS = ['', 'active','new','large','veterans','archive','surprise'];

function pi_filters(mixed $raw): array
{
    if (!is_string($raw) || strlen($raw)>5000) throw new InvalidArgumentException('Filtros no válidos.');
    $input = json_decode($raw, true);
    if (!is_array($input)) throw new InvalidArgumentException('Revisa los filtros.');
    $filters = [];
    foreach (['recent'=>['7','30','90','180','year','archive'], 'age'=>['under1','1to3','3to5','over5','over10'],
              'kind'=>['episodic','serial'], 'explicit'=>['exclude','only'], 'sort'=>PI_ORDERS] as $key=>$values) {
        $value = $input[$key] ?? '';
        if ($value === '') continue;
        if (!in_array($value,$values,true)) throw new InvalidArgumentException('Opción de filtro desconocida.');
        if ($value !== 'relevance') $filters[$key]=$value;
    }
    foreach (['lang','host','author'] as $key) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !preg_match('/^[^\p{C}]{0,80}$/uD',$value)) throw new InvalidArgumentException('Texto de filtro no válido.');
        $value=trim($value);
        if ($value==='') continue;
        if ($key==='lang' && $value!=='other' && !preg_match('/^[a-z]{2,3}$/D',$value)) throw new InvalidArgumentException('Idioma no válido.');
        $filters[$key]=$value;
    }
    foreach (['min','max'] as $key) {
        if (!isset($input[$key]) || $input[$key]==='') continue;
        $value=filter_var($input[$key], FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
        if ($value===false) throw new InvalidArgumentException('Introduce un número de episodios válido.');
        $filters[$key]=$value;
    }
    if (isset($filters['min'],$filters['max']) && $filters['min']>$filters['max'])
        throw new InvalidArgumentException('El mínimo de episodios supera el máximo.');
    $cats=$input['cats'] ?? [];
    if (!is_array($cats) || count($cats)>200) throw new InvalidArgumentException('Selección de categorías no válida.');
    foreach ($cats as $id) {
        if (!is_int($id) || $id<1 || $id>1099511637775) throw new InvalidArgumentException('Categoría no válida.');
    }
    if ($cats) {
        $cats=array_values(array_unique($cats)); sort($cats,SORT_NUMERIC); $filters['cats']=$cats;
    }
    return $filters;
}

function pi_statement(PDO $db,string $sql,array $args): PDOStatement
{
    $st=$db->prepare($sql);
    foreach ($args as $i=>$value) $st->bindValue($i+1,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);
    $st->execute();
    return $st;
}

function pi_words(string $s): string
{
    preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $s, $words);
    return implode(' AND ',array_map(static fn($w)=>'"'.$w.'"*',$words[0]));
}

// FTS contiene las etiquetas originales del volcado, que pueden ser nombres o números.
function pi_topic_match(PDO $db,array $categories,string $query): string
{
    $name=radio_fold($query);
    foreach ($categories as $category) {
        if (radio_fold($category['label'])!==$name) continue;
        $id=$category['id'];
        $rows=pi_statement($db,'SELECT id,original FROM categories WHERE n>0 AND (id=? OR parent=?) ORDER BY id',[$id,$id]);
        $aliases=[];
        foreach ($rows as $row) {
            preg_match_all('/[\p{L}\p{M}\p{N}]+/u',$row['original'],$tokens);
            if ($tokens[0]) $aliases[]='"'.implode(' ',$tokens[0]).'"';
            $aliases[]='"'.(int)$row['id'].'"';
        }
        if ($aliases) return 'topics : ('.implode(' OR ',array_unique($aliases)).')';
    }
    return '';
}

function pi_match(string $words,string $author,int $tier,string $topic=''): string
{
    $parts=[];
    if ($words!=='') {
        $title='title : ('.$words.')';
        $by='author : ('.$words.')';
        $all=$topic===''?$words:'('.$words.') OR ('.$topic.')';
        $parts[]=match($tier) {
            0=>$title, 1=>'('.$by.' NOT '.$title.')',
            2=>'(('.$all.') NOT ('.$title.' OR '.$by.'))', default=>'('.$all.')'
        };
    }
    if ($author!=='') $parts[]='author : ('.$author.')';
    return implode(' AND ',$parts);
}

function pi_predicates(array $f,string $collection,DateTimeImmutable $day): array
{
    $where=[]; $args=[];
    $add=static function(string $sql,mixed $v) use (&$where,&$args): void {$where[]=$sql; $args[]=$v;};
    if (($f['lang'] ?? '')==='other') {
        $where[]="f.lang IS NOT NULL AND f.lang NOT IN ('es','en','de','fr','it','pt','ca','gl','eu')";
        unset($f['lang']);
    }
    foreach (['lang','host','kind'] as $key) if (isset($f[$key])) $add('f.'.$key.'=?',$f[$key]);
    if (isset($f['explicit'])) $add('f.explicit=?',$f['explicit']==='only'?1:0);
    if (isset($f['min'])) $add('f.episodes>=?',$f['min']);
    if (isset($f['max'])) $add('f.episodes<=?',$f['max']);
    $ago=static fn(string $delta): int=>$day->modify('-'.$delta)->getTimestamp();
    if (isset($f['recent'])) {
        $recent=$f['recent'];
        if ($recent==='archive') $add('f.newest<?',$ago('1 year'));
        elseif ($recent==='year') $add('f.newest>=?',$ago('1 year'));
        else $add('f.newest>=?',$ago(((int)$recent-1).' days'));
    }
    switch ($f['age'] ?? '') {
        case 'under1': $add('f.oldest>?',$ago('1 year')); break;
        case '1to3': $add('f.oldest<=?',$ago('1 year')); $add('f.oldest>?',$ago('3 years')); break;
        case '3to5': $add('f.oldest<=?',$ago('3 years')); $add('f.oldest>=?',$ago('5 years')); break;
        case 'over5': $add('f.oldest<?',$ago('5 years')); break;
        case 'over10': $add('f.oldest<?',$ago('10 years')); break;
    }
    switch ($collection) {
        case 'active': $add('f.newest>=?',$ago('6 days')); break;
        case 'new': $add('f.oldest>=?',$ago('89 days')); break;
        case 'large': $where[]='f.episodes>500'; break;
        case 'veterans': $add('f.oldest<?',$ago('5 years')); $add('f.newest>=?',$ago('89 days')); break;
        case 'archive': $add('f.newest<?',$ago('1 year')); $where[]='f.episodes>=50'; break;
    }
    return [$where,$args];
}

// Choose among the existing equality indexes using this edition's own counts.
function pi_filter_index(array $filters,array $options): string
{
    unset($filters['sort']);
    if (count($filters)<2 || array_diff(array_keys($filters),['lang','host','cats'])) return '';
    $sizes=[];
    if (isset($filters['host'])) $sizes['facet_host']=$options['hosts'][$filters['host']] ?? 0;
    if (isset($filters['lang']) && $filters['lang']!=='other') $sizes['facet_lang']=$options['languages'][$filters['lang']] ?? 0;
    if (!$sizes) return '';
    asort($sizes,SORT_NUMERIC);
    $index=array_key_first($sizes);
    if (!empty($filters['cats'])) {
        $categoryRows=0;
        foreach ($options['categories'] as $cat) {
            if (in_array($cat['id'],$filters['cats'],true)) $categoryRows+=$cat['n'];
        }
        if ($categoryRows<=$sizes[$index]) return '';
    }
    return $index;
}

function pi_source(array $criteria,string $match,array $cats,bool $page=false,string $index=''): array
{
    [$where,$args]=$criteria;
    $from='facets f'; $id='f.id';
    if ($index!=='') $from.=' INDEXED BY '.$index;
    if ($match!=='') {
        if ($index!=='') {
            // Direct rowid probes are cheap for the one- and two-letter FTS prefix indexes.
            // Longer prefixes expand the vocabulary. Expand them only once per page.
            $where[]=preg_match('/"[\p{L}\p{N}\p{M}]{3,}"/u',$match)
                ? 'f.id IN (SELECT rowid FROM terms WHERE terms MATCH ?)'
                : 'EXISTS (SELECT 1 FROM terms WHERE rowid=f.id AND terms MATCH ?)';
        } else {
            $from='terms JOIN facets f ON f.id=terms.rowid';
            $where[]='terms MATCH ?'; $id='terms.rowid';
        }
        $args[]=$match;
    }
    if ($cats) {
        $slots=implode(',',array_fill(0,count($cats),'?'));
        if (count($cats)===1 && $match==='' && $index==='') {
            $from.=' JOIN catmap c ON c.id=f.id'; $where[]='c.cat=?'; $id='c.id';
        } elseif ($match!=='' || $page) {
            $where[]="EXISTS (SELECT 1 FROM catmap c WHERE c.id=f.id AND c.cat IN ($slots))";
        } else {
            $where[]="f.id IN (SELECT id FROM catmap WHERE cat IN ($slots))";
        }
        array_push($args,...$cats);
    }
    return [$from,$where,$args,$id];
}

function pi_total(PDO $db,array $info,array $options,array $filters,string $collection,array $criteria,string $match,string $day,string $facetIndex=''): int
{
    $cats=$filters['cats'] ?? [];
    $visible=$filters; unset($visible['sort']);
    if ($collection==='surprise') $collection='';
    if (!$visible && $collection==='' && $match==='') return (int)$info['official'];
    if (count($visible)===1 && $collection==='' && $match==='') {
        if (($visible['lang'] ?? '')==='other') return array_sum(array_diff_key($options['languages'],array_flip(['es','en','de','fr','it','pt','ca','gl','eu'])));
        if (isset($visible['lang'])) return $options['languages'][$visible['lang']] ?? 0;
        if (isset($visible['host'])) return $options['hosts'][$visible['host']] ?? 0;
        if (count($cats)===1) {
            foreach ($options['categories'] as $cat) if ($cat['id']===$cats[0]) return $cat['n'];
            return 0;
        }
    }
    $key=hash('sha256',json_encode([$info['build_id'],$day,$criteria,$cats,$match]));
    $dir=podcast_cache_dir();
    $file=$dir.'/pi-count-'.substr($key,0,2).'.json';
    $hit=is_file($file)?json_decode((string)@file_get_contents($file),true):null;
    if (($hit['key'] ?? '')===$key && is_int($hit['n'] ?? null)) return $hit['n'];
    [$from,$where,$args]=pi_source($criteria,$match,$cats,$facetIndex!=='',$facetIndex);
    if ($collection==='veterans' && !$visible && $match==='') $from='facets f INDEXED BY facet_activity_age';
    if ($match!=='' && !$criteria[0] && !$cats) {
        $from='terms'; $where=['terms MATCH ?','rowid<=?']; $args=[$match,(int)$info['max_official']];
    }
    if(!empty($info['snpi']))$where[]=($from==='terms'?'rowid':'f.id').' NOT IN (SELECT id FROM snpi.hidden)';
    $n=(int)pi_statement($db,'SELECT count(*) FROM '.$from.($where?' WHERE '.implode(' AND ',$where):''),$args)->fetchColumn();
    if (is_dir($dir) || @mkdir($dir,0700)) radio_write_file($file,json_encode(['key'=>$key,'n'=>$n]));
    return $n;
}

// Criterios anidados. Se toma como referencia la edición de la copia local.
// Un programa no sube indefinidamente en el orden por publicar más fragmentos.
function pi_activity(int $date): array
{
    return [
        ['f.newest>=? AND f.episodes>=100 AND f.oldest<=?', [$date-29*86400,$date-730*86400]],
        ['f.newest>=? AND f.episodes>=12', [$date-89*86400]],
    ];
}

// Con pocos resultados, se agrupan en una sola lectura de las coincidencias.
// Con un catálogo amplio se recorre el índice por fecha en grupos excluyentes.
// Ambos caminos usan el mismo desempate (fecha e ID) y paginación por cursor.
function pi_ranked(PDO $db,array $criteria,string $match,array $cats,string $title,
                   int $date,?array $last,int $limit,string $index): array
{
    [$from,$where,$args]=pi_source($criteria,$match,$cats,false,$index);
    $order='CASE '; $keys=[];
    if ($title!=='') {
        $order.='WHEN f.alpha=? THEN 4 ';
        $keys=[$title];
    }
    foreach (pi_activity($date) as $i=>[$test,$values]) {
        $order.='WHEN '.$test.' THEN '.(2-$i).' ';
        array_push($keys,...$values);
    }
    $order.='ELSE 0 END';
    $query="SELECT f.id, $order AS rating, coalesce(f.newest,0) AS stamp FROM ".$from;
    if ($where) $query.=' WHERE '.implode(' AND ',$where);
    $sql='SELECT id FROM ('.$query.') ranked';
    $params=array_merge($keys,$args);
    if ($last) {
        $pos=pi_statement($db,"SELECT $order FROM facets f WHERE f.id=?",array_merge($keys,[(int)$last['id']]))->fetchColumn();
        $sql.=' WHERE (rating,stamp,id)<(?,?,?)';
        array_push($params,(int)$pos,(int)$last['newest'],(int)$last['id']);
    }
    $sql.=' ORDER BY rating DESC, stamp DESC, id DESC LIMIT ?';
    $params[]=$limit;
    return pi_statement($db,$sql,$params)->fetchAll(PDO::FETCH_COLUMN);
}

function pi_slice(PDO $db,array $criteria,string $match,array $cats,string $column,bool $desc,
                  string $band,?array $last,int $seed,int $limit,int $total,string $index=''): array
{
    if ($index==='' && $match!=='' && $column!=='id' && $total>50000) {
        $index=(in_array('f.lang=?',$criteria[0],true)?'facet_lang_':'facet_').$column;
    }
    $probeCats=$total>=25000 || $match!=='' || $criteria[0];
    [$from,$where,$args,$id]=pi_source($criteria,$match,$cats,(bool)$probeCats,$index);
    $key=$column==='id'?$id:'f.'.$column;
    if ($band==='known') $where[]=$key.' IS NOT NULL';
    if ($band==='null') {$where[]=$key.' IS NULL'; $key=$id;}
    if ($band==='tail' || $band==='head') {$where[]=$key.($band==='tail'?'>=?':'<?'); $args[]=$seed;}
    $op=$desc?'<':'>';
    if ($last) {
        if ($key===$id) {$where[]=$id.$op.'?'; $args[]=(int)$last['id'];}
        else {
            $where[]="($key,f.id) $op (?,?)";
            $args[]=$last[$column]; $args[]=(int)$last['id'];
        }
    }
    $direction=$desc?' DESC':' ASC';
    $order=$key.$direction.($key===$id?'':', f.id'.$direction);
    $sql='SELECT '.$id.' AS id FROM '.$from.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY '.$order.' LIMIT ?';
    $args[]=$limit;
    return pi_statement($db,$sql,$args)->fetchAll(PDO::FETCH_COLUMN);
}

// Inicio solo necesita una página de fichas, nunca una búsqueda FTS ni un COUNT global.
function pi_home_page(PDO $db,array $info,array $params): array
{
    $rev=$info['build_id'];
    $options=json_decode($info['options'],true,512,JSON_THROW_ON_ERROR);
    $f=pi_filters($params['filters'] ?? '{}');
    if (($params['q']??'')!=='' || ($params['collection']??'')!=='' ||
        array_diff(array_keys($f),['lang','cats','recent','explicit','sort']) ||
        ($f['explicit']??'')!=='exclude' || ($f['sort']??'')!=='newest')
        throw new InvalidArgumentException('Filtros de sugerencias no válidos.');
    $category=$params['category']??'';
    if(!is_string($category)||!preg_match('/^[^\p{C}]{0,80}$/uD',$category))
        throw new InvalidArgumentException('Categoría de sugerencias no válida.');
    $response=['mode'=>'snapshot','advanced'=>true,'homeSuggest'=>true,'revision'=>$rev,
        'next'=>null,'podcasts'=>[],'total'=>null];
    if($category!=='' && empty($f['cats'])){
        $ids=[];$fold=radio_fold($category);
        foreach($options['categories']??[] as $c){
            if(radio_fold((string)$c['label'])===$fold)$ids[]=(int)$c['id'];
        }
        // An unknown category is an empty stage, not a text search.
        if(!$ids)return $response;
        $f['cats']=array_values(array_unique($ids));sort($f['cats'],SORT_NUMERIC);
    }
    $day=new DateTimeImmutable('today',new DateTimeZone('UTC'));
    $criteria=pi_predicates($f,'',$day);
    if(!empty($info['snpi']))$criteria[0][]='f.id NOT IN (SELECT id FROM snpi.hidden)';
    $criteria[0][]='f.id<=?';$criteria[1][]=(int)$info['max_official'];
    $sig=substr(hash('sha256',json_encode(['home-suggest-v1',$rev,$day->format('Y-m-d'),$f])),0,20);
    $last=null;$after=$params['after']??'0';
    if(!is_string($after)&&!is_int($after))throw new InvalidArgumentException('Página no válida.');
    if((string)$after!=='0'&&$after!==''){
        if(($params['revision']??'')!==$rev)return ['mode'=>'restart'];
        if(!preg_match('/^([a-f0-9]{20})\.(\d{1,18})$/D',(string)$after,$m))
            throw new InvalidArgumentException('Cursor de sugerencias no válido.');
        if($m[1]!==$sig)return ['mode'=>'restart'];
        $last=pi_statement($db,'SELECT id,newest FROM facets WHERE id=?',[(int)$m[2]])->fetch();
        if(!$last||$last['newest']===null)return ['mode'=>'restart'];
    }
    // Use the catalogue's date index, including its language prefix when available.
    // Do not touch the FTS table; older MAMP SQLite builds may not support its tokenizer.
    $index=in_array('f.lang=?',$criteria[0],true)?'facet_lang_newest':'facet_newest';
    $ids=array_map('intval',pi_slice($db,$criteria,'',$f['cats']??[],'newest',true,'known',$last,0,
        PODCAST_SNAPSHOT_PAGE+1,PHP_INT_MAX,$index));
    if(count($ids)>PODCAST_SNAPSHOT_PAGE){array_pop($ids);$response['next']=$sig.'.'.end($ids);}
    if(!$ids)return $response;
    $slots=implode(',',array_fill(0,count($ids),'?'));
    $rows=pi_statement($db,"SELECT p.*, f.lang, f.episodes, f.newest, c.label AS category FROM programs p
        JOIN facets f ON f.id=p.id LEFT JOIN categories c ON c.id=f.main WHERE p.id IN ($slots)",$ids);
    $cards=[];
    while($r=$rows->fetch()){
        $show=podcast_snapshot_program($r);
        $show['meta']=array_filter(['lang'=>$r['lang'],'episodes'=>$r['episodes'],'newest'=>$r['newest'],
            'category'=>$r['category'],'author'=>$r['author']?:null],static fn($v)=>$v!==null);
        $cards[(int)$r['id']]=$show;
    }
    foreach($ids as $id){
        if(!isset($cards[$id]))continue;
        $show=$cards[$id];
        if(!empty($show['directoryOnly'])||empty($show['feed']))continue;
        if(function_exists('sn_banned')&&sn_banned($show))continue;
        if(function_exists('rp_ivoox_blocked')&&rp_ivoox_blocked($show))continue;
        $response['podcasts'][]=$show;
    }
    return $response;
}

function pi_page(PDO $db,array $info,array $params,string $q): array
{
    $rev=$info['build_id'];
    $options=json_decode($info['options'],true,512,JSON_THROW_ON_ERROR);
    $f=pi_filters($params['filters'] ?? '{}');
    $collection=$params['collection'] ?? '';
    if (!in_array($collection,PI_COLLECTIONS,true)) throw new InvalidArgumentException('Colección desconocida.');
    $day=new DateTimeImmutable('today',new DateTimeZone('UTC'));
    $criteria=pi_predicates($f,$collection,$day);
    $words=pi_words($q); $author=pi_words($f['author'] ?? '');
    $sort=$f['sort'] ?? 'relevance';
    if ($sort==='relevance' && $words==='') {
        $sort=match($collection) {
            'active','veterans','archive'=>'newest', 'new'=>'newShows', 'large'=>'most', default=>'relevance'
        };
    }
    if ($collection==='surprise') $sort='shuffle';
    $sorts=['relevance'=>['id',false], 'newest'=>['newest',true], 'oldestLast'=>['newest',false],
            'most'=>['episodes',true], 'least'=>['episodes',false], 'az'=>['alpha',false], 'za'=>['alpha',true],
            'newShows'=>['oldest',true], 'veteran'=>['oldest',false], 'shuffle'=>['shuffle',false]];
    [$column,$desc]=$sorts[$sort];
    $seed=0;
    if ($sort==='shuffle') {
        $seed=isset($params['seed'])?filter_var($params['seed'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>4294967295]]):random_int(0,4294967295);
        if ($seed===false) throw new InvalidArgumentException('Selección aleatoria no válida.');
    }
    $date=(new DateTimeImmutable($info['edition'],new DateTimeZone('UTC')))->getTimestamp();
    $title=radio_fold(strtr(trim($q),['ñ'=>'n~','Ñ'=>'n~']));
    $bands=match(true) {
        $sort==='shuffle'=>['tail','head'], $sort==='relevance' && $words!==''=>['title','author','other'],
        $sort==='relevance'=>['catalogue'], default=>['known','null']
    };
    $sig=substr(hash('sha256',json_encode(['ranking-v2',$rev,$day->format('Y-m-d'),$f,$q,$collection,$seed])),0,20);
    $response=['mode'=>'snapshot','advanced'=>true,'revision'=>$rev,'edition'=>$info['edition'],
        'dateSource'=>$info['date_source'],'next'=>null,'seed'=>$seed,'podcasts'=>[],'total'=>0];
    if (($params['known'] ?? '')!==$rev) $response['options']=$options;
    // Cada posición representa un grupo de resultados y su filtro de texto.
    // La firma incluye el algoritmo para rechazar cursores del orden anterior.
    $after=$params['after'] ?? '0'; $start=0; $last=null;
    if (!is_string($after) && !is_int($after)) throw new InvalidArgumentException('Página no válida.');
    if ((string)$after!=='0' && $after!=='') {
        if (($params['revision'] ?? '')!==$rev) return ['mode'=>'restart'];
        if (!preg_match('/^([a-f0-9]{20})\.(\d{1,2})\.(\d{1,18})$/D',(string)$after,$m)) throw new InvalidArgumentException('Página no válida.');
        if ($m[1]!==$sig) return ['mode'=>'restart'];
        $start=(int)$m[2];
        $last=pi_statement($db,'SELECT * FROM facets WHERE id=?',[(int)$m[3]])->fetch();
        if (!$last) return ['mode'=>'restart'];
    }
    if (($q!=='' && $words==='') || (!empty($f['author']) && $author==='')) return $response;
    $topic=$words!=='' ? pi_topic_match($db,$options['categories'],$q) : '';
    $match=pi_match($words,$author,-1,$topic);
    if ($match!=='' && !podcast_snapshot_can_search_index($db))
        throw new RuntimeException('Este PHP necesita SQLite con FTS5 para buscar texto. Los filtros sin texto siguen disponibles.');
    $facetIndex=$match==='' && in_array($collection,['','surprise'],true) ? pi_filter_index($f,$options) : '';
    $response['total']=pi_total($db,$info,$options,$f,$collection,$criteria,$match,$day->format('Y-m-d'),$facetIndex);
    if (!$response['total']) return $response;
    if(!empty($info['snpi']))$criteria[0][]='f.id NOT IN (SELECT id FROM snpi.hidden)';
    $groups=[];
    $large=$response['total']>50000;
    foreach ($bands as $band) {
        $tier=array_search($band,['title','author','other'],true);
        $search=$tier===false ? $match : pi_match($words,$author,$tier,$topic);
        if ($sort!=='relevance') {
            $groups[]=[$band,$search,$criteria,''];
        } elseif (!$large) {
            $groups[]=['ranked',$search,$criteria,$band==='title'?$title:''];
        } else {
            // Evita ordenar millones de filas y conserva las fichas sin fecha.
            [$where,$args]=$criteria;
            if ($band==='title') {
                $groups[]=['exact',$search,[array_merge($where,['f.alpha=?']),array_merge($args,[$title])],''];
                $where[]='f.alpha IS NOT ?'; $args[]=$title;
            }
            $undated=[$where,$args];
            foreach (pi_activity($date) as [$test,$values]) {
                $groups[]=['known',$search,[array_merge($where,[$test]),array_merge($args,$values)],''];
                $where[]='NOT coalesce(('.$test.'),0)';
                array_push($args,...$values);
            }
            $groups[]=['known',$search,[$where,$args],''];
            $groups[]=['null',$search,$undated,''];
        }
    }
    if (!isset($groups[$start])) return ['mode'=>'restart'];
    $page=[];
    $wanted=$last ? PODCAST_SNAPSHOT_PAGE+1 : min(PODCAST_SNAPSHOT_PAGE+1,$response['total']);
    for ($i=$start; $i<count($groups) && count($page)<$wanted; $i++) {
        [$band,$search,$rules,$exact]=$groups[$i];
        $cursor=$i===$start?$last:null;
        $limit=$wanted-count($page);
        $cats=$f['cats'] ?? [];
        if ($band==='ranked' || $band==='exact') {
            $ids=pi_ranked($db,$rules,$search,$cats,$exact,$date,$cursor,$limit,$band==='exact'?'facet_alpha':$facetIndex);
        } else {
            $rank=$sort==='relevance';
            $idx=$rank ? (in_array('f.lang=?',$rules[0],true)?'facet_lang_newest':'facet_newest') : '';
            $ids=pi_slice($db,$rules,$search,$cats,$rank?'newest':$column,$rank || $desc,$band,
                          $cursor,$seed,$limit,$response['total'],$idx);
        }
        foreach ($ids as $id) $page[(int)$id]=[(int)$id,$i];
    }
    if (count($page)>PODCAST_SNAPSHOT_PAGE) {
        array_pop($page); [$id,$band]=end($page); $response['next']=$sig.'.'.$band.'.'.$id;
    }
    if ($page) {
        $ids=array_column($page,0);
        $slots=implode(',',array_fill(0,count($ids),'?'));
        $rows=pi_statement($db,"SELECT p.*, f.lang, f.episodes, f.newest, c.label AS category FROM programs p
            JOIN facets f ON f.id=p.id LEFT JOIN categories c ON c.id=f.main WHERE p.id IN ($slots)",$ids);
        $cards=[];
        foreach ($rows as $r) {
            $show=podcast_snapshot_program($r);
            $show['meta']=array_filter(['lang'=>$r['lang'],'episodes'=>$r['episodes'],'newest'=>$r['newest'],'category'=>$r['category'],'author'=>$r['author'] ?: null],static fn($v)=>$v!==null);
            $cards[$r['id']]=$show;
        }
        foreach ($ids as $id) if(!function_exists('sn_banned')||!sn_banned($cards[$id]))$response['podcasts'][]=$cards[$id];
    }
    return $response;
}
