<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
if(isset($argv[2]))putenv('RADIOAPP_PODCAST_INDEX_DB='.$argv[2]);
$inc=$argv[1].'/includes';
require $inc.'/runtime.php';
$config=radio_configuration();
require $inc.'/podcasts.php';
require_once __DIR__.'/sn-pi.php';
$db=podcast_snapshot_db();
if(!$db)throw new RuntimeException('No se encuentra el catálogo.');
$info=$db->query('SELECT name,value FROM info')->fetchAll(PDO::FETCH_KEY_PAIR);
if(empty($info['build_id']))throw new RuntimeException('Se requiere el catálogo v2.');
$path=$db->query('pragma database_list')->fetch()['file'].'.snpi';
$max=(int)$info['max_official'];
echo "Edición ".$info['edition']." · fichas oficiales ".$info['official']."\n";
$aliases=sn_pi_aliases();$built=[];
foreach(podcast_catalog() as $id=>$p)$built[$id]=sn_pi_key($p['feed']??'');
$key=static function($url,$builtin,$id)use($aliases,$built){
    $k=($built[$builtin]??'')?:sn_pi_key((string)$url);
    return $k===''?'invalid:'.$id:($aliases[$k]??$k);
};
$db->sqliteCreateFunction('snkey',$key,3);
$db->sqliteCreateFunction('snok',static fn($url)=>(int)isset($aliases[sn_pi_key((string)$url)]),1);
$tmp=$path.'.'.bin2hex(random_bytes(6));
register_shutdown_function(static function()use($tmp){if(is_file($tmp))@unlink($tmp);});
$out=new PDO('sqlite:'.$tmp,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$out->exec('CREATE TABLE hidden(id INTEGER PRIMARY KEY,winner INTEGER); CREATE TABLE meta(edition TEXT,rev TEXT,off INTEGER,n INTEGER,opts TEXT)');
$out->beginTransaction();$insert=$out->prepare('INSERT INTO hidden VALUES(?,?)');
echo "Preparando índice auxiliar en disco. Puede tardar varios minutos.\n";
$sql="SELECT p.id,snkey(p.url,p.builtin,p.id) AS k FROM programs p LEFT JOIN facets f ON f.id=p.id
 ORDER BY k,(p.id<=$max) DESC,".($aliases?'snok(p.url) DESC,':'')." f.newest DESC,
 ((coalesce(p.author,'')!='')+(coalesce(p.image,'')!='')+(coalesce(p.summary,'')!='')+(coalesce(p.title,'')!='')) DESC,
 f.episodes DESC,(p.url LIKE 'https://%') DESC,p.id ASC";
$options=json_decode($info['options'],true,512,JSON_THROW_ON_ERROR);
$lost=[];
$facet=$db->prepare('SELECT lang,host FROM facets WHERE id=?');
$cats=$db->prepare('SELECT cat FROM catmap WHERE id=?');
$prev=null;$n=$off=$count=0;
foreach($db->query($sql) as $row){
    $id=(int)$row['id'];$count++;
    if($row['k']!==$prev){$winner=$id;$prev=$row['k'];continue;}
    $insert->execute([$id,$winner]);$n++;if($id<=$max){
        $off++;$facet->execute([$id]);$f=$facet->fetch();$facet->closeCursor();
        foreach(['lang'=>'languages','host'=>'hosts'] as $col=>$group)
            if(isset($options[$group][$f[$col]]))$options[$group][$f[$col]]--;
        $cats->execute([$id]);foreach($cats as $c)$lost[$c['cat']]=($lost[$c['cat']]??0)+1;
    }
}
if($count!==(int)$info['total'])throw new RuntimeException("Revisar cardinalidad programs/facets: $count frente a ".$info['total']);
foreach($options['categories'] as &$cat)$cat['n']-=$lost[$cat['id']]??0;
unset($cat);
$out->prepare('INSERT INTO meta VALUES(?,?,?,?,?)')->execute([$info['build_id'],bin2hex(random_bytes(6)),$off,$n,json_encode($options,JSON_THROW_ON_ERROR)]);
$out->commit();
echo "Duplicados inequívocos excluidos: $n (oficiales: $off).\n";
if((int)$out->query('SELECT count(*) FROM hidden')->fetchColumn()!==$n)throw new RuntimeException('Índice auxiliar incompleto');
$insert=null;$out=null;
if(!rename($tmp,$path))throw new RuntimeException('No se pudo instalar el índice');
