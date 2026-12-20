<?php
declare(strict_types=1);

require_once __DIR__.'/podcast-discovery.php';
require_once __DIR__.'/sn-pi.php';

const PODCAST_SNAPSHOT_APP = 1380009033;
const PODCAST_SNAPSHOT_PAGE = 48;

function podcast_snapshot_db(): ?PDO
{
    $path = getenv('RADIOAPP_PODCAST_INDEX_DB') ?: ($GLOBALS['config']['podcast_index_db'] ?? dirname(__DIR__, 3).'/radioapp-datos/podcastindex.sqlite');
    if (!is_string($path)) return null;
    // The enriched snapshot is built alongside v1. A v0.7.1 rollback reopens the original.
    $sibling=str_ends_with($path,'.sqlite') ? substr($path,0,-7).'.v2.sqlite' : $path.'.v2.sqlite';
    if (!str_ends_with($path,'.v2.sqlite') && is_file($sibling)) $path=$sibling;
    if (!is_file($path)) return null;
    if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('El catálogo está instalado. Activa PDO_SQLite en el PHP que sirve Sintonauta.');
    }
    $db = new PDO('sqlite:'.$path, null, null, [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY
    ]);
    $db->exec('PRAGMA query_only=ON');
    $db->exec('PRAGMA trusted_schema=OFF');
    if ((int)$db->query('PRAGMA application_id')->fetchColumn() !== PODCAST_SNAPSHOT_APP
        || !in_array((int)$db->query('PRAGMA user_version')->fetchColumn(),[1,2],true)) {
        throw new RuntimeException('El catálogo local requiere una actualización.');
    }
    return $db;
}

function podcast_snapshot_program(array $row): array
{
    $entry = (int)$row['id'];
    if (isset(podcast_catalog()[$row['builtin'] ?? ''])) {
        $known=podcast_catalog()[$row['builtin']];
        $alt=podcast_cover_https((string)$row['image']);
        if($alt && $alt!==$known['logo'] && podcast_index_feed_key($known['feed'])===podcast_index_feed_key((string)$row['url']))
            $known['coverAlternates']=[$alt];
        return $known + ['entry'=>$entry];
    }
    $title = radio_text(podcast_text($row['title']), 200) ?: 'Podcast #'.$entry;
    $matches = podcast_index_results([[
        'collectionName'=>$title, 'feedUrl'=>$row['url'], 'artworkUrl600'=>$row['image'],
        'artistName'=>$row['author'], 'primaryGenreName'=>$row['topics'],
        'description'=>podcast_description_text($row['summary'])
    ]]);
    $program = reset($matches);
    $indexWeb = 'https://podcastindex.org/podcast/'.$entry;
    if (!$program) {
        // Preserve every official listing, including those with an unusable feed URL.
        return ['id'=>'ficha-'.$entry, 'name'=>$title, 'provider'=>'podcastindex', 'short'=>'PI',
            'description'=>'RSS no disponible', 'logo'=>podcast_cover_https((string)$row['image']) ?: 'assets/icon-192.png', 'color'=>'#36594b',
            'entry'=>$entry, 'directoryOnly'=>true, 'web'=>$indexWeb];
    }
    if (($program['provider'] ?? '') === 'podcastindex') $program['web'] = $indexWeb;
    return $program + ['entry'=>$entry];
}

function podcast_snapshot_can_search_index(PDO $db): bool
{
    try {
        // Opening the table also checks that PHP can initialize the tokenizer used by its builder.
        $db->query('SELECT rowid FROM terms LIMIT 0');
        return true;
    } catch (PDOException $error) {
        $message = strtolower($error->getMessage());
        if (str_contains($message, 'no such module: fts5') || str_contains($message, 'tokenizer')
            || str_contains($message, 'vtable constructor failed: terms') || str_contains($message, 'unrecognized option')) {
            return false;
        }
        throw $error;
    }
}

function podcast_snapshot_page(array $params): array
{
    $q = $params['q'] ?? '';
    $scope = $params['scope'] ?? 'all';
    if (!is_string($q) || !preg_match('/^[^\p{C}]{0,80}$/uD', $q)
        || !in_array($scope, ['all','podcastindex'], true)) {
        throw new InvalidArgumentException('Revisa la búsqueda o la página solicitada.');
    }
    $db = podcast_snapshot_db();
    if (!$db) return ['mode'=>'missing', 'notice'=>'Instala el catálogo SQLite de Podcast Index para consultar sus fichas.'];
    $info = $db->query('SELECT name,value FROM info')->fetchAll(PDO::FETCH_KEY_PAIR);
    $unique=isset($info['build_id']) && sn_pi_attach($db,$info);
    if ($scope === 'podcastindex' && isset($info['build_id']) && ($params['home_suggest']??'')==='1') return pi_home_page($db,$info,$params);
    if ($scope === 'podcastindex' && isset($info['build_id'])) return pi_page($db,$info,$params,trim($q));
    $after=filter_var($params['after'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($after===false && isset($params['revision'])) return ['mode'=>'restart'];
    if ($after===false) throw new InvalidArgumentException('Página no válida.');
    $revision = substr(hash('sha256', $info['snapshot'].'|'.$info['total'].'|'.($info['build_id']??'')), 0, 20);
    if ($after && ($params['revision'] ?? '') !== $revision) return ['mode'=>'restart'];

    $q = trim($q);
    $ceiling = $scope === 'podcastindex' ? (int)$info['max_official'] : PHP_INT_MAX;
    $from = 'programs p';
    $key = 'p.id';
    $where = [];
    $bindings = [];
    $total=$q==='' ? (int)$info[$scope === 'all' ? 'total' : 'official'] : null;
    if ($q !== '') {
        preg_match_all('/[\p{L}\p{N}\p{M}]+/u', $q, $words);
        $fts = $words[0] && $info['search'] === 'fts5' && podcast_snapshot_can_search_index($db);
        if (!$words[0] && isset($info['build_id'])) {
            $where[]='0'; $total=0;
        } elseif ($fts) {
            $from = 'terms JOIN programs p ON p.id=terms.rowid';
            $key = 'terms.rowid';
            $where[] = 'terms MATCH ?';
            $bindings[] = pi_words($q);
            if ($scope === 'all' && isset($info['build_id'])) {
                $global=$info; $global['build_id'].=':all'; $global['max_official']=PHP_INT_MAX;
                $total=pi_total($db,$global,[],[],'',[[],[]],$bindings[0],'');
            }
        } elseif (isset($info['build_id'])) {
            throw new RuntimeException('Este PHP necesita SQLite con FTS5 para buscar texto en el catálogo.');
        } else {
            foreach ($words[0] ?: [$q] as $word) {
                $where[] = "(p.title || ' ' || p.author || ' ' || p.topics) LIKE ? ESCAPE '!'";
                $bindings[] = '%'.strtr($word,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            }
        }
    }
    if($unique)$where[]='p.id NOT IN (SELECT id FROM snpi.hidden)';
    $where[] = $key.' > ?';
    $where[] = $key.' <= ?';
    $sql = 'SELECT p.* FROM '.$from.' WHERE '.implode(' AND ', $where).' ORDER BY '.$key.' LIMIT '.(PODCAST_SNAPSHOT_PAGE + 1);
    $statement = $db->prepare($sql);
    foreach ($bindings as $i=>$value) $statement->bindValue($i+1, $value);
    $statement->bindValue(count($bindings)+1, $after, PDO::PARAM_INT);
    $statement->bindValue(count($bindings)+2, $ceiling, PDO::PARAM_INT);
    $statement->execute();
    $rows = $statement->fetchAll();
    $more = count($rows) > PODCAST_SNAPSHOT_PAGE;
    if ($more) array_pop($rows);
    $last = end($rows);
    return ['mode'=>'snapshot', 'advanced'=>false,'edition'=>$info['edition'] ?? $info['snapshot'],
        'legacy'=>!isset($info['build_id']), 'podcasts'=>array_values(array_filter(array_map('podcast_snapshot_program',$rows),static fn($r)=>!function_exists('sn_banned')||!sn_banned($r))),
        'next'=>$more ? (int)$last['id'] : null, 'revision'=>$revision,
        'total'=>$total];
}

function podcast_snapshot_candidate(string $id, mixed $entry): array
{
    $entry = filter_var($entry, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$entry) throw new RadioAccountError('Identificador de catálogo incorrecto.',400);
    $db = podcast_snapshot_db();
    if ($db) {
        $query = $db->prepare('SELECT * FROM programs WHERE id=?');
        $query->execute([$entry]);
        $row = $query->fetch();
        if ($row) {
            $show = podcast_snapshot_program($row);
            if ($show['id'] === $id && empty($show['directoryOnly'])) return $show;
        }
    }
    throw new RadioAccountError('La ficha ha cambiado. Actualiza los resultados y vuelve a añadirla.',409);
}

// A changed index ID must never lend artwork to an unrelated subscription.
function podcast_display_collection(array $user,array $ids):array {
    $shows=array_intersect_key(podcast_user_catalog($user),array_flip($ids));
    $query=null;
    try{
        foreach($shows as $id=>$p){
            if(empty($p['feed']) || ($p['provider']??'')!=='podcastindex')continue;
            $entry=(int)($p['entry']??0);
            if(!$entry && preg_match('~^https://podcastindex\.org/podcast/(\d+)/?$~D',$p['web']??'',$m))$entry=(int)$m[1];
            if($entry<1)continue;
            if(!$query){
                $db=podcast_snapshot_db();
                if(!$db)break;
                if ((int)$db->query('PRAGMA user_version')->fetchColumn()===2) {
                    $query=$db->prepare('SELECT p.url,p.image,f.lang,c.label AS category FROM programs p LEFT JOIN facets f ON f.id=p.id LEFT JOIN categories c ON c.id=f.main WHERE p.id=?');
                } else $query=$db->prepare('SELECT url,image FROM programs WHERE id=?');
            }
            $query->execute([$entry]);
            $row=$query->fetch();
            if(!$row || podcast_index_feed_key($p['feed'])!==podcast_index_feed_key((string)$row['url']))continue;
            $meta=array_filter(['lang'=>$row['lang']??null,'category'=>$row['category']??null],static fn($v)=>is_string($v)&&$v!=='');
            if ($meta) $shows[$id]['meta']=$meta+($p['meta']??[]);
            $current=podcast_cover_https((string)$row['image']);
            if($current!=='' && $current!==($p['logo']??'')){
                $shows[$id]['coverAlternates']=array_values(array_filter([$p['logo']??'']));
                $shows[$id]['logo']=$current;
            }
        }
    }catch(RuntimeException $e){ /* Collection works with the saved metadata if SQLite is unavailable. */ }
    return array_values($shows);
}
