<?php
declare(strict_types=1);
// Diagnóstico local de las consultas reales. Ejecutar con el mismo PHP que sirve la web.
if (PHP_SAPI!=='cli') {http_response_code(404); exit;}
require_once __DIR__.'/podcasts.php';

final class PiMeasuredStatement extends PDOStatement
{
    private array $bindings=[];
    protected function __construct(private stdClass $probe) {}
    public function bindValue(string|int $param, mixed $value, int $type=PDO::PARAM_STR): bool
    {
        $this->bindings[$param]=[$value,$type];
        return parent::bindValue($param,$value,$type);
    }
    public function execute(?array $params=null): bool
    {
        $plan=$this->probe->explain->prepare('EXPLAIN QUERY PLAN '.$this->queryString);
        foreach ($this->bindings as $i=>[$value,$type]) $plan->bindValue($i,$value,$type);
        $plan->execute($params);
        $this->probe->plans[]=array_column($plan->fetchAll(PDO::FETCH_ASSOC),'detail');
        return parent::execute($params);
    }
}

try {
    if (!isset($argv[1]) || !is_file($argv[1])) throw new RuntimeException('Uso: php probar_podcast_index.php /ruta/al/catalogo.sqlite');
    putenv('RADIOAPP_PODCAST_INDEX_DB='.realpath($argv[1]));
    $db=podcast_snapshot_db();
    $info=$db->query('select name,value from info')->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!isset($info['build_id'])) throw new RuntimeException('Esta prueba requiere el catálogo de la v0.8.0.');
    $probe=(object)['explain'=>podcast_snapshot_db(),'plans'=>[]];
    $db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[PiMeasuredStatement::class,[$probe]]);
    // Un marcador propio evita reutilizar recuentos de otra ejecución. Solo vive en memoria.
    $info['build_id'].=bin2hex(random_bytes(5));
    $cases=[
        ['Catálogo completo','',[], ''],['Español · A-Z','',['lang'=>'es','sort'=>'az'],''],
        ['Categorías principales sin texto','',['cats'=>[67,86]],''],
        ['Tema traducido y familia · Ciencia','Ciencia',['lang'=>'es'],''],
        ['Español · iVoox · deportes o ciencia','',['lang'=>'es','host'=>'iVoox','cats'=>[67,86]],''],
        ['Español · RTVE Play','',['lang'=>'es','host'=>'RTVE Play'],''],
        ['Otros idiomas disponibles','',['lang'=>'other'],''],
        ['Fútbol o baloncesto','',['cats'=>[88,96]],''],
        ['Español · deportes o medicina','',['lang'=>'es','cats'=>[86,32],'sort'=>'newest'],''],
        ['Ciencia o medicina','',['cats'=>[67,32]],''],['Autor','',['author'=>'radio nacional'],''],
        ['FTS · ciclismo','ciclismo',[],''],['FTS · una letra','a',[],''],['FTS frecuente por último episodio','radio',['sort'=>'newest'],''],
        ['Texto y filtros combinados','radio',['lang'=>'es','cats'=>[86,32],'recent'=>'year','explicit'=>'exclude','sort'=>'newest'],''],
        ['Más episodios','',['sort'=>'most'],''],['Recientes por antigüedad','',['sort'=>'newShows'],''],
        ['Activos','',[],'active'],['Nuevos','',[],'new'],['Grandes catálogos','',[],'large'],
        ['Veteranos activos','',[],'veterans'],['Joyas del archivo','',[],'archive'],
        ['Sorpréndeme en español','',['lang'=>'es'],'surprise']
    ];
    $result=['edicion'=>$info['edition'],'oficiales'=>(int)$info['official'],'sqlite'=>$db->query('select sqlite_version()')->fetchColumn(),
             'php'=>PHP_VERSION,'fecha_utc'=>gmdate('c'),'pruebas'=>[]];
    foreach ($cases as [$name,$q,$f,$collection]) {
        fwrite(STDERR,'Midiendo '.$name."…\n");
        $params=['filters'=>json_encode($f),'collection'=>$collection,'known'=>$info['build_id'],'seed'=>'1893456789'];
        $probe->plans=[];
        $start=hrtime(true); $page=pi_page($db,$info,$params,$q); $first=(hrtime(true)-$start)/1e6;
        $plans=$probe->plans;
        $times=[];
        foreach ([1,2,3] as $i) {
            $start=hrtime(true); $repeat=pi_page($db,$info,$params,$q); $times[]=(hrtime(true)-$start)/1e6;
            if ($repeat['total']!==$page['total'] || array_column($repeat['podcasts'],'entry')!==array_column($page['podcasts'],'entry'))
                throw new LogicException('Resultado inestable en '.$name);
        }
        sort($times);
        $second=null;
        if ($page['next']!==null) {
            $start=hrtime(true);
            $next=pi_page($db,$info,$params+['after'=>$page['next'],'revision'=>$page['revision']],$q);
            $second=round((hrtime(true)-$start)/1e6,2);
            if (array_intersect(array_column($page['podcasts'],'entry'),array_column($next['podcasts'],'entry')))
                throw new LogicException('Página repetida en '.$name);
        }
        $result['pruebas'][]=['caso'=>$name,'filtros'=>(object)$f,'texto'=>$q,'coleccion'=>$collection,'total'=>$page['total'],
            'primera_ms'=>round($first,2),'mediana_tres_ms'=>round($times[1],2),'segunda_pagina_ms'=>$second,'planes'=>$plans];
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
} catch (Throwable $err) {fwrite(STDERR,$err->getMessage()."\n"); exit(1);}
