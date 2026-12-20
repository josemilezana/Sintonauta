<?php
declare(strict_types=1);
define('SF_FYYD_ENABLED', getenv('SINTONAUTA_FYYD') !== '0');
require __DIR__.'/includes/auth.php';
if ($guest && $access) $user=radio_listener();
// Los clientes antiguos también deben respetar la descarga directa.
if (isset($_GET['download_audio']) || isset($_GET['mrr_photo'])) {
    http_response_code(410);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error'=>'Función retirada. Actualiza la página y usa el enlace del editor.']);
    exit;
}
if (isset($_GET['directory'])) {
 header('Content-Type: application/json; charset=utf-8');
 $method = $_SERVER['REQUEST_METHOD'];
 if (!$access) { http_response_code(401); echo json_encode(['error'=>'Recarga la página e inicia sesión para usar el directorio.']); exit; }
 if ($method === 'POST' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
  http_response_code(403); echo json_encode(['error'=>'La sesión ha cambiado. Recarga la página.']); exit;
 }
 session_write_close();
 require_once __DIR__.'/includes/directory.php';
 require_once __DIR__.'/includes/dial.php';
 try {
  $response = radio_directory_response(is_string($_GET['directory']) ? $_GET['directory'] : '', $method, require __DIR__.'/stations.php');
  echo json_encode($response, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
 } catch (Throwable $err) {
  $code = match (true) {
   $err instanceof RadioAccountError => $err->getCode(), $err instanceof InvalidArgumentException => 400, $err instanceof OutOfBoundsException => 404,
   $err instanceof BadMethodCallException => 405, default => 503,
  };
  http_response_code($code);
  $message = $err instanceof RuntimeException || $err instanceof LogicException ? $err->getMessage() : 'No se pudo completar la operación. Vuelve a intentarlo.';
  echo json_encode(['error'=>$message], JSON_INVALID_UTF8_SUBSTITUTE);
 }
 exit;
}
if (isset($_GET['pod_browse']) || isset($_GET['pod_index']) || isset($_GET['pod_directory']) || isset($_GET['podcast'])) {
 header('Content-Type: application/json; charset=utf-8');
 if (!$access) { http_response_code(401); echo json_encode(['error'=>'La sesión ha caducado. Recarga e inicia sesión.']); exit; }
 session_write_close();
 require_once __DIR__.'/includes/podcasts.php';
 if (isset($_GET['pod_browse'])) {
  try {
   echo json_encode(podcast_snapshot_page($_GET), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
  } catch (InvalidArgumentException $err) {
   http_response_code(400); echo json_encode(['error'=>$err->getMessage(),'code'=>'filters']);
  } catch (PDOException $err) {
   http_response_code(503);
   $msg=strtolower($err->getMessage());
   $code=str_contains($msg,'no such table')||str_contains($msg,'no such column')||str_contains($msg,'no such index')?'schema':(str_contains($msg,'unable to open')||str_contains($msg,'readonly')?'catalogue':'sqlite_query');
   if (($_GET['home_suggest']??'')==='1') error_log('Sintonauta sugerencias: '.$code.' · '.$err->getMessage());
   echo json_encode(['error'=>'No se pudo leer la copia local de Podcast Index. Comprueba su ruta y sus permisos.','code'=>$code]);
  } catch (RuntimeException $err) {
   http_response_code(503);
   $msg=$err->getMessage();$code=str_contains($msg,'PDO_SQLite')?'sqlite_driver':(str_contains($msg,'requiere una actualización')?'schema':'query');
   echo json_encode(['error'=>$msg,'code'=>$code]);
  } catch (Throwable $err) {
   if (($_GET['home_suggest']??'')!=='1') throw $err;
   error_log('Sintonauta sugerencias: '.get_class($err).' · '.$err->getMessage());
   http_response_code(500); echo json_encode(['error'=>'No se pudieron generar las sugerencias.','code'=>'server']);
  }
  exit;
 }
 if (isset($_GET['pod_index'])) {
  try {
   $result = podcast_index_search(podcast_index_query($_GET['q'] ?? null));
   echo json_encode(['podcasts'=>array_values(array_filter($result['programs'],static fn($s)=>!sn_banned($s))), 'stale'=>$result['stale']], JSON_INVALID_UTF8_SUBSTITUTE);
  } catch (InvalidArgumentException $err) {
   http_response_code(400); echo json_encode(['error'=>$err->getMessage()]);
  } catch (RuntimeException $err) {
   http_response_code(502); echo json_encode(['error'=>$err->getMessage()]);
  }
  exit;
 }
 if(isset($_GET['pod_directory'])){echo json_encode(array_values(array_filter(podcast_catalog(),static fn($s)=>!sn_banned($s))),JSON_INVALID_UTF8_SUBSTITUTE);exit;}
 $catalog=podcast_user_catalog($user);$id=is_string($_GET['podcast']??null)?$_GET['podcast']:'';
 if ($access && !isset($catalog[$id]) && preg_match('/^pi-[a-f0-9]{64}$/D',$id)) {
  require_once __DIR__.'/includes/podcast-library.php';
  try {
   $saved=radio_podcast_library($user['id'],static fn(array &$state): array => radio_saved_podcast($state,$id));
   if ($saved) {
    $record=reset($saved)['show'];
    // Antes de la v0.6.1 las listas guardaban la web pública, pero podían omitir el RSS.
    if (empty($record['feed'])) {
     $raw=@file_get_contents(podcast_cache_dir().'/'.$id.'.json');
     $cached=is_string($raw) ? json_decode($raw,true) : null;
     if (($cached['show']['id'] ?? null)===$id) $record=$cached['show'];
    }
    if (!empty($record['feed'])) $catalog[$id]=$record;
    elseif (!isset($_GET['preview'])) {
     $items=array_values($saved);
     usort($items,static fn($a,$b)=>($b['publishedAt'] ?? 0)<=>($a['publishedAt'] ?? 0));
     sn_show_guard($record);rp_check_ivoox($record);echo json_encode(sn_filter(['show'=>$record,'episodes'=>$items,'savedOnly'=>true],$record),JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
   }
  } catch (Throwable $err) { radio_json_error($err); }
 }
 if (!isset($catalog[$id])) { http_response_code(404); echo json_encode(['error'=>'Podcast desconocido.']);exit; }
 try{sn_show_guard($catalog[$id]);}catch(Throwable $err){radio_json_error($err);}
 if (rp_ivoox_blocked($catalog[$id])) {
   http_response_code(403);echo json_encode(['error'=>'Revisa la conexión con iVoox en Mi cuenta.','provider'=>'ivoox']);exit;
 }
 if(isset($_GET['preview'])){
  $episode = $_GET['preview'];
  if(!is_string($episode) || !preg_match('/^[0-9a-f]{64}$/D',$episode)) { http_response_code(400); echo json_encode(['error'=>'Episodio inválido.']); exit; }
  try { echo json_encode(['preview'=>podcast_check_preview($catalog[$id],$episode)]); }
  catch(Throwable $error) { echo json_encode(['preview'=>null]); }
  exit;
 }
 $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5000]]);
 if($page===false){http_response_code(400);echo json_encode(['error'=>'Página inválida.']);exit;}
 try { echo json_encode(sn_filter($id==='mrr-radio'?mrr_page($catalog[$id],$page,$page===1?60:900):podcast_ivoox_labels(podcast_load($catalog[$id],60),$catalog[$id]),$catalog[$id]),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); }
 catch(RadioAccountError $error) { radio_json_error($error); }
 catch(Throwable $error) { http_response_code(502); echo json_encode(['error'=>'No se pudieron cargar los episodios. Reintenta o abre la web del podcast.']); }
 exit;
}
$exitIcon = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10 4H5.75A1.75 1.75 0 0 0 4 5.75v12.5C4 19.22 4.78 20 5.75 20H10M9 12h11m-4.5-4.5L20 12l-4.5 4.5"/></svg>';
$stations = [];
$dialError = '';
if ($access) {
 require_once __DIR__.'/includes/directory.php';
 require_once __DIR__.'/includes/dial.php';
 $stations = require __DIR__.'/stations.php';
 try { $stations = array_map('sn_station',radio_dial($stations)); }
 catch (RuntimeException $err) { $dialError = $err->getMessage(); }
}
$savedNavigation = $user['navigation'] ?? [];
$section = 'home'; // Inicio siempre es la entrada predeterminada.
?><!doctype html>
<html lang="es"<?=$showGate ? '' : ' class="has-dock"'?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#192e2a"><title>Sintonauta · Radio y podcasts</title><link rel="icon" href="assets/icon.svg?v=1.0.4" type="image/svg+xml"><link rel="apple-touch-icon" href="assets/icon-192.png?v=1.0.4"><link rel="manifest" href="manifest.webmanifest"><link rel="stylesheet" href="assets/privacidad.css?v=1.0.4"><link rel="stylesheet" href="assets/app.css?v=1.0.4"><?php if ($access && !$showGate): ?><link rel="stylesheet" href="assets/podcast-discovery.css?v=1.4.0"><link rel="stylesheet" href="assets/navigation.css?v=0.9.1"><link rel="stylesheet" href="assets/home.css?v=1.1.0-dev5"><link rel="stylesheet" href="assets/stats.css?v=1.3.0"><link rel="stylesheet" href="assets/podcast-tools.css?v=1.2.0-dev3"><?php endif; ?><?php if ($showGate && $page==='login'): ?>
<link rel="stylesheet" href="assets/instalar.css?v=1.0.4">
<script src="assets/instalar.js?v=1.0.4" defer></script>
<?php endif; ?><script src="assets/atras.js?v=1.0.4" defer></script><link rel="stylesheet" href="assets/acceso.css?v=1.0.4"><link rel="stylesheet" href="assets/derechos.css?v=1.0.4">
<script id="sn-policy" type="application/json"><?=json_encode($access?sn_public_policy()+['external'=>$user['external_art']['enabled']??true,'cleared'=>$user['history_cleared']??0]:null,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script defer src="assets/politica.js?v=1.3.0"></script><script defer src="assets/derechos.js?v=1.0.4"></script><link rel="stylesheet" href="assets/home-login.css?v=1.2.0-dev6"><script src="assets/home-login.js?v=1.2.0-dev6" defer></script></head>
<body<?=$guest?' class="guest"':''?>><?php if($showGate): ?>
<header<?= $page === 'login' ? ' class="login-header"' : '' ?>><a class="brand" href="./"><img src="assets/icon.svg?v=1.0.4" alt="" width="31" height="31" class="rp-mark"> Sintonauta <small class="brand-version">v1.4.0</small></a>
<?php if ($page === 'login'): ?>
<a class="github-link sn-github" href="https://github.com/josemilezana/Sintonauta" target="_blank" rel="noopener noreferrer" title="GitHub · Código fuente" aria-label="Ver Sintonauta en GitHub"><img src="assets/vendor/mark-github-24.svg" width="24" height="24" alt=""></a>
<?php endif; ?>
</header>
<?php require __DIR__.'/includes/android-update-panel.php'; require __DIR__.'/includes/gate.php'; require __DIR__.'/includes/creditos.php'; if (!$access): ?><script src="assets/downloads.js?v=1.0.4" defer></script><?php endif; ?>
<?php else: ?>
<main class="dial-main">
<?php require __DIR__.'/includes/android-update-panel.php'; ?>
<?php if(($user['terms']['version']??'')!==SN_TERMS): ?><button type="button" class="sn-link sn-update" id="sn-update">Nuevas condiciones · Revisar en Mi cuenta →</button><?php endif; ?>
<?php require __DIR__.'/includes/home-panel.php'; require __DIR__.'/includes/stats-panel.php'; ?>
<section id="radio-panel" aria-label="Radio"<?=$section==='radio' ? '' : ' hidden'?>>
<?php if ($dialError): ?><p class="error" role="alert"><?=e($dialError)?></p><?php endif; ?>
<section class="dial-tools" aria-label="Filtrar emisoras">
<?php radio_collection_search(false, count($stations)); ?>
</section>
<dialog class="catalog-dialog" id="directory-dialog" aria-labelledby="directory-title" data-csrf="<?=e($_SESSION['csrf'])?>">
<div class="directory-header"><div><h2 class="directory-title" id="directory-title" tabindex="-1" autofocus>Añadir emisora</h2><p>Emisoras de España · Audio por HTTPS</p></div><button type="button" id="directory-close" class="exit-icon" aria-label="Cerrar buscador de emisoras" title="Cerrar buscador de emisoras"><?=$exitIcon?></button></div>
<div class="directory-body">
  <form class="directory-search" id="directory-form" role="search" aria-label="Directorio de emisoras españolas">
    <label for="directory-query">Buscar por nombre, zona o estilo</label>
    <div class="directory-input-row"><input type="search" id="directory-query" placeholder="Radio Galega, Madrid, jazz…" maxlength="80" autocomplete="off"><button type="submit" class="quiet">Buscar</button></div>
  </form>
  <div class="directory-content">
  <div class="directory-category"><label for="directory-kind">Tipo de emisora</label><select id="directory-kind"><option value="all">Todas</option><option value="standard">Estándar</option><option value="community">Libres y comunitarias</option></select></div>
<div class="directory-category"><label for="directory-category">Añadir a la categoría</label><select id="directory-category"><?php foreach(RADIO_CATEGORIES as $category): ?><option><?=e($category)?></option><?php endforeach; ?></select></div>
  <details id="directory-saved" hidden><summary>Mis emisoras añadidas <span id="directory-saved-count"></span></summary><ul id="directory-saved-list"></ul></details>
  <p class="directory-feedback" id="directory-feedback" role="status" aria-live="polite"></p>
  <p class="directory-status" id="directory-status" role="status" aria-live="polite"></p>
  <ul class="directory-results" id="directory-results" aria-label="Resultados del directorio"></ul>
  <button id="directory-retry" type="button" class="quiet directory-action" hidden>Reintentar</button>
  <button id="directory-more" type="button" class="quiet directory-action" hidden>Mostrar más resultados</button>
</div></div></dialog>
<div class="dial-content">
<p class="order-help" id="order-help" hidden>Arrastra una emisora por el asa o muévela con las flechas.</p>
<p class="collection-notice" id="dial-notice" role="status" aria-live="polite"></p>
<span id="order-announcement" class="visually-hidden" role="status" aria-live="polite"></span>
<section id="station-list" class="stations" aria-label="Emisoras">
<?php foreach ($stations as $s) radio_card($s, true); ?>
</section><div id="empty-results" class="empty-results" hidden><h3 id="empty-title">No hay emisoras con esos filtros</h3><p id="empty-hint">Prueba otro nombre o selecciona otra categoría.</p><button id="clear-filters" type="button" class="quiet">Limpiar filtros</button> <button id="directory-from-empty" type="button" class="quiet" aria-haspopup="dialog">Buscar en España</button></div>

</div></section>
<section id="podcast-panel" aria-label="Podcasts"<?=$section==='podcasts' ? '' : ' hidden'?>>
<?php $podcastIds = $user['podcasts'] ?? RADIO_DEFAULT_PODCASTS; ?>
<div id="pod-library">
  <section class="dial-tools" aria-label="Filtrar podcasts"><?php radio_collection_search(true, count($podcastIds)); ?></section>
  <div class="dial-content">
    <p class="order-help" id="pod-order-help" hidden>Arrastra un podcast por el asa o muévelo con las flechas.</p>
    <p class="collection-notice" id="pod-notice" role="status"></p>
    <span class="visually-hidden" id="pod-announcement" role="status"></span>
    <div class="library-links"><button class="quiet" type="button" id="lists-open" aria-haspopup="dialog">Mis listas</button><button class="quiet" type="button" id="favorites-open" aria-haspopup="dialog">Mis favoritos</button><button class="quiet" type="button" id="downloads-open" aria-haspopup="dialog">Mis descargas</button></div>
    <button type="button" class="quiet sn-pt-queue-link" id="sn-queue-open" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h14M4 10h14M4 15h8M17 13l5 4-5 4z"/></svg>Escuchar después</button>
    <div class="sn-pt-toolbar"><select id="sn-folder-filter" aria-label="Filtrar por carpeta"><option value="all">Todas las carpetas</option></select><button type="button" class="quiet" id="sn-folder-open" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>Carpetas</button></div>
    <p id="news-status" class="collection-notice" role="status"></p>
    <p id="pod-status" role="status"></p>
    <section id="podcast-catalog" class="stations" aria-label="Mis podcasts"></section>
  </div>
</div>
<dialog class="catalog-dialog" id="pod-picker" data-fyyd="<?=SF_FYYD_ENABLED?'1':'0'?>"  aria-labelledby="pod-title">
  <div class="directory-header">
    <div class="pi-heading"><img src="assets/icon-192.png" width="36" height="36" alt=""><div><h2 class="directory-title" id="pod-title" tabindex="-1" autofocus>Añadir podcast</h2><p>Podcast Index</p></div></div>
    <button type="button" id="pod-close" class="exit-icon" aria-label="Cerrar buscador de podcasts" title="Cerrar buscador de podcasts"><?=$exitIcon?></button>
  </div>
  <div class="directory-body">
    <form class="directory-search" id="pod-find-form" role="search" aria-label="Catálogo de podcasts">
      <label class="visually-hidden" for="pod-find">Buscar por título, autor o tema</label>
      <div class="pi-search-input">
        <svg class="pi-icon" width="19" height="19" aria-hidden="true"><use href="assets/podcast-filter-icons.svg?v=0.9.2#search"></use></svg>
        <input type="search" id="pod-find" maxlength="80" placeholder="Título, autor o tema…" enterkeyhint="search" autocomplete="off">
      </div>
      <div class="pi-search-foot">
        <span id="pi-date" class="pi-note" hidden></span>
        <button type="button" class="pi-jump" id="pi-jump" aria-controls="pi-results-start" hidden><span id="pi-jump-label">Resultados</span><span id="pi-result-count" hidden></span><svg class="pi-icon" width="15" height="15" aria-hidden="true"><use href="assets/podcast-filter-icons.svg#down"></use></svg></button>
      </div>
    </form>
    <div class="directory-content" id="pi-layout">
      <div id="pi-filter-column">
        <?php require __DIR__.'/includes/podcast-filters.php'; ?>
      </div>
      <section id="pi-results-start" tabindex="-1" aria-label="Resultados del catálogo">
        <div class="pi-toolbar" id="pi-toolbar" hidden>
          <label for="pi-sort">Ordenar</label>
          <select id="pi-sort">
            <option value="relevance">Relevancia</option><option value="shuffle" hidden disabled>Orden aleatorio</option>
            <option value="newest">Último episodio más reciente</option><option value="oldestLast">Último episodio más antiguo</option>
            <option value="most">Mayor número de episodios</option><option value="least">Menor número de episodios</option>
            <option value="az">Título A-Z</option><option value="za">Título Z-A</option>
            <option value="newShows">Podcasts más recientes</option><option value="veteran">Podcasts más veteranos</option>
          </select>
          <button type="button" class="quiet" id="pi-discover" aria-expanded="false" aria-controls="pi-collections"><svg class="pi-icon" width="18" height="18" aria-hidden="true" focusable="false"><use href="assets/podcast-filter-icons.svg#compass"></use></svg> Descubrir</button>
        </div>
        <div id="pi-ranking" hidden>
          <span id="pi-relevance" hidden>Se priorizan el título, el autor, la actividad reciente y la trayectoria. El catálogo no incluye escuchas.</span>
          <a id="pi-ivoox-top" target="_blank" rel="noopener noreferrer" href="https://www.ivoox.com/top100_hb.html" hidden>Los 100 más escuchados de la semana en iVoox <svg width="12" height="12" viewBox="0 0 16 16" stroke="currentColor" fill="none" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 12.5l9-9m-7 0h7v7"/></svg></a>
        </div>
        <div class="pi-collections" id="pi-collections" hidden aria-label="Descubrir podcasts"></div>
        <div id="pi-chips" class="pi-chips" aria-label="Filtros activos" hidden></div>
        <p class="directory-feedback" id="pod-feedback" role="status"></p>
        <p class="directory-status" id="pod-total" role="status" tabindex="-1"></p>
        <ul class="directory-results" id="pod-options" aria-label="Resultados del catálogo"></ul>
        <button type="button" class="quiet directory-action" id="pod-retry" hidden>Reintentar</button>
        <nav id="pod-paging" aria-label="Páginas del catálogo" hidden><button type="button" class="quiet" id="pod-prev">← Anterior</button><button type="button" class="quiet" id="pod-next">Siguiente →</button></nav>
        <button type="button" class="quiet directory-action" id="pod-more" hidden>Mostrar más resultados</button>
      </section>
    </div>
  </div>
  <section id="pi-detail" class="pi-detail" aria-label="Ficha del podcast" hidden>
    <button type="button" class="quiet" id="pi-back">← Resultados</button>
    <h3 id="pi-detail-title" tabindex="-1"></h3><p id="pi-detail-meta"></p><p id="pi-detail-text"></p>
    <button type="button" class="quiet" id="pi-detail-action"></button><a id="pi-detail-web" target="_blank" rel="noopener noreferrer">Ver ficha ↗</a>
  </section>
</dialog>
<template id="pod-order-controls"><?php radio_order_controls('{nombre}'); ?></template>
<script type="application/json" id="pod-selection"><?=json_encode($podcastIds)?></script>
<section id="episode-panel" hidden aria-label="Episodios">
<div class="episode-header" id="episode-header">
<div class="episode-heading"><h2 id="show-title" tabindex="-1"></h2><button type="button" class="quiet sn-stats-episode" id="sn-stats-podcast">Estadísticas</button><a id="show-web" target="_blank" rel="noopener noreferrer">Web del podcast ↗</a></div>
<div class="episode-tools" role="search" aria-label="Filtrar episodios">
  <button type="button" id="podcast-back" class="quiet sn-pt-back" aria-label="Volver a los podcasts" title="Volver a los podcasts"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m7-7-7 7 7 7"/></svg></button>
  <input id="episode-search" type="search" aria-label="Filtrar episodios por título o descripción" placeholder="Buscar…" autocomplete="off">
  <label class="sn-pt-inline-state" title="Filtrar por estado"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg><select id="sn-episode-filter" aria-label="Filtrar por estado"><option value="all">Todos</option><option value="unheard">Sin oír</option><option value="partial">En curso</option><option value="done">Escuchados</option></select></label>
  <span id="episode-count" role="status" aria-live="polite"></span>
</div>

</div>
<div class="dial-content episode-list"><button type="button" id="archive-newest" class="quiet" hidden>Ir a los más recientes</button><p id="feed-status" role="status"></p><button id="feed-retry" class="quiet" hidden>Reintentar</button><div id="episodes"></div><div id="episode-sentinel" aria-hidden="true" hidden></div><button type="button" class="quiet" id="sn-episode-more" hidden>Cargar más episodios del archivo</button><button id="archive-retry" class="quiet" hidden>Reintentar carga</button><p id="older-status" role="status"></p></div>
</section></section>
<section id="tv-panel" aria-label="TV"<?=$section==='tv' ? '' : ' hidden'?>><p>Próximamente</p></section>
<?php require __DIR__.'/includes/account-panel.php'; ?>
<?php require __DIR__.'/includes/eleccion.php'; ?>
</main>
<div id="playback-dock">
<section class="player" aria-label="Reproductor" hidden>
  <div class="player-bar">
    <button type="button" id="player-locate" class="playing-info" disabled><span id="player-logo" class="mini-logo">◉</span><span class="player-text">
      <strong id="player-title">Elige una emisora</strong>
      <span class="player-caption"><span id="player-region">Sintonauta</span><span id="status" role="status" aria-live="polite">Lista para escuchar</span></span>
    </span></button>
    <button id="toggle" type="button" class="play" aria-label="Reproducir" disabled></button>
    <button id="player-expand" type="button" aria-expanded="false" aria-controls="player-options" aria-label="Ampliar reproductor" title="Ampliar reproductor"><span aria-hidden="true"></span></button>
  </div>
  <progress id="mini-progress" aria-label="Progreso del episodio" value="0" max="1" hidden></progress>
  <div id="player-options" hidden>
    <div id="podcast-controls" hidden>
      <div class="seek-row">
        <button class="seek-step" id="skip-back" type="button" aria-label="Retroceder 15 segundos">↶ 15 s</button>
        <span id="elapsed">0:00</span><input id="seek" aria-label="Posición del episodio" type="range" min="0" max="0" value="0" step="1" disabled><span id="duration">0:00</span>
        <button class="seek-step" id="skip-forward" type="button" aria-label="Avanzar 15 segundos">15 s ↷</button>
      </div>
      <div class="pod-playback-tools">
        <button type="button" class="player-tool" id="episode-prev" title="Episodio anterior" aria-label="Episodio anterior" disabled><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 5v14"/><path d="M19 5.5 8.5 12 19 18.5z" fill="currentColor" stroke-width="1"/></svg></button>
        <label class="playback-choice"><select id="pod-rate" aria-label="Velocidad de reproducción">
          <?php for ($tenths = 5; $tenths <= 15; $tenths++): $rate = (string) ($tenths / 10); ?>
          <option value="<?=$rate?>"<?=$tenths === 10 ? ' selected' : ''?>><?=str_replace('.', ',', $rate)?>×</option>
          <?php endfor; ?>
        </select></label>
        <button type="button" class="player-tool" id="sleep-open" title="Temporizador" aria-label="Temporizador" aria-haspopup="dialog" aria-controls="sleep-dialog"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 6.8v5.5l3.5 2"/></svg></button>
        <button type="button" class="player-tool" id="player-add" title="Añadir a lista" aria-label="Añadir a lista" aria-haspopup="dialog" aria-controls="playlist-dialog" disabled><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v8m-4-4h8"/></svg></button>
        <button type="button" class="player-tool favorite-action" id="player-favorite" aria-label="Añadir a favoritos" aria-pressed="false" disabled></button>
        <button type="button" class="player-tool download-action" id="player-download" aria-label="Descargar episodio" disabled></button>
        <button type="button" class="player-tool" id="episode-next" title="Episodio siguiente" aria-label="Episodio siguiente" disabled><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 5v14"/><path d="m5 5.5 10.5 6.5L5 18.5z" fill="currentColor" stroke-width="1"/></svg></button>
      </div>
    </div>
    <p id="player-action-status" role="status"></p><div class="player-right"><label class="volume">Volumen <input id="volume" type="range" min="0" max="1" step="0.05" value="0.8"></label><button type="button" id="pod-mode" aria-pressed="false" aria-label="Reproducción aleatoria" title="Cambiar el orden del siguiente episodio" hidden>Cronológico</button><a id="official" target="_blank" rel="noopener noreferrer" hidden>Web oficial ↗</a></div>
  </div>
  <audio id="audio" data-native-timer preload="none"></audio>
</section>
<nav class="bottom-nav" aria-label="Navegación principal" data-updated="<?=(int)($savedNavigation['updated'] ?? 0)?>">
<?php
$tabs = [
    'home' => ['home', 'Inicio', 'M3 11l9-8 9 8 M5 10v11h14V10 M10 21v-7h4v7'],
    'radio' => ['radio', 'Radio', 'M4 8l14-5M4 9h16v12H4z M7 12h6 M7 15h4 M18 15.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0'],
    'podcasts' => ['podcast', 'Podcasts', 'M9 10V7a3 3 0 0 1 6 0v3a3 3 0 0 1-6 0z M6 10a6 6 0 0 0 12 0 M12 16v4 M9 20h6'],
    'tv' => ['tv', 'TV', 'M3 8h18v12H3z M8 3l4 4 4-4 M8 22h8'],
    'account' => ['account', 'Mi cuenta', 'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0z M4 21v-2a8 6 0 0 1 16 0v2']
];
foreach ($tabs as $name => [$id, $label, $path]): ?>
  <button type="button" id="<?=$id?>-tab" data-section="<?=$name?>" aria-controls="<?=$id?>-panel"<?=$section===$name ? ' aria-current="page"' : ''?>>
    <span class="nav-symbol"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="<?=$path?>"/></svg></span>
    <span><?=$label?></span>
  </button>
<?php endforeach; ?>
</nav>
</div>
<dialog id="sn-folder-dialog" class="catalog-dialog" aria-labelledby="sn-folder-title">
 <div class="directory-header"><h2 id="sn-folder-title" class="directory-title">Mis carpetas</h2><button type="button" class="exit-icon" id="sn-folder-close" aria-label="Cerrar carpetas" title="Cerrar"><?=$exitIcon?></button></div>
 <div class="directory-body playlist-body">
  <form id="sn-folder-create"><label for="sn-folder-name">Nueva carpeta</label><div class="directory-input-row"><input class="sn-pt-input" id="sn-folder-name" maxlength="60" required placeholder="Historia, ciencia…"><button type="submit" class="quiet">Crear</button></div></form>
  <p id="sn-folder-status" class="sn-pt-status" role="status"></p>
  <section class="sn-folder-section"><h3>Organizar carpetas</h3><div id="sn-folder-list"></div></section>
  <section class="sn-folder-section"><h3>Asignar podcasts</h3><p class="sn-pt-note">Cada podcast puede estar en una carpeta. Eliminar una carpeta no elimina ninguna suscripción.</p><input class="sn-pt-input" type="search" id="sn-folder-search" placeholder="Buscar en mi colección" aria-label="Buscar podcast para asignar"><div id="sn-folder-assignment"></div></section>
 </div>
</dialog>
<dialog id="playlist-dialog" class="catalog-dialog" aria-labelledby="playlist-title">
  <div class="directory-header"><h2 class="directory-title" id="playlist-title" tabindex="-1">Mis listas</h2><button type="button" id="lists-close" class="exit-icon" aria-label="Cerrar listas" title="Cerrar listas"><?=$exitIcon?></button></div>
  <div class="directory-body playlist-body">
    <form id="list-create"><label for="list-name">Nueva lista</label><div class="directory-input-row"><input id="list-name" maxlength="80" placeholder="Nombre de la lista" required><button class="quiet">Crear</button></div></form>
    <p id="list-feedback" role="status"></p><div id="list-content"></div>
  </div>
</dialog>
<dialog class="catalog-dialog sleep-dialog" id="sleep-dialog" aria-labelledby="sleep-title">
  <div class="directory-header"><h2 class="directory-title" id="sleep-title" tabindex="-1" autofocus>Temporizador</h2><button type="button" id="sleep-close" class="exit-icon" aria-label="Cerrar temporizador" title="Cerrar temporizador"><?=$exitIcon?></button></div>
  <div class="sleep-body">
    <p id="sleep-remaining" hidden></p>
    <div class="sleep-presets" role="group" aria-label="Pausar la reproducción dentro de">
      <?php foreach ([15=>'15 min', 30=>'30 min', 45=>'45 min', 60=>'1 h', 90=>'1 h 30 min', 120=>'2 h'] as $minutes => $label): ?>
      <button type="button" class="quiet" data-minutes="<?=$minutes?>"><?=$label?></button>
      <?php endforeach; ?>
    </div>
    <form id="sleep-custom">
      <label for="sleep-minutes">Personalizado (minutos)</label>
      <div><input id="sleep-minutes" type="number" min="1" step="1" inputmode="numeric" required><button class="quiet" type="submit">Activar</button></div>
    </form>
    <button type="button" class="quiet" id="sleep-clear" hidden>Cancelar temporizador</button>
  </div>
</dialog>
<script src="assets/podcast-source.js?v=1.0.4" defer></script>
<script src="assets/privacidad.js?v=1.0.4" defer></script>
<script id="listening-data" type="application/json"><?=json_encode(['point'=>$user['listening_point'] ?? null, 'clock'=>(int)(microtime(true)*1000)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script id="account-data" type="application/json"><?=json_encode(radio_public_user($user) + ['guest'=>$guest,'deviceSession'=>($_SESSION['device_session'] ??= bin2hex(random_bytes(16))),'sessionEnd'=>($_SESSION['started']+604800)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
<script src="assets/downloads.js?v=1.0.4" defer></script><script src="assets/accounts.js?v=1.0.4" defer></script><script src="assets/opml.js?v=1.3.0" defer></script>
<script src="assets/access.js?v=0.5.4" defer></script>
<?php require_once __DIR__.'/includes/podcasts.php'; ?><script id="podcast-data" type="application/json"><?=json_encode(podcast_display_collection($user,$podcastIds),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?></script>
<script id="station-data" type="application/json"><?=json_encode($stations,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?></script><script src="assets/vendor/hls.min.js" defer></script><script src="assets/filters.js?v=0.2.2" defer></script><script src="assets/radio-live.js?v=1.0.4" defer></script><script src="assets/app.js?v=1.2.0-dev3" defer></script><script src="assets/dial-controls.js?v=0.9.0" defer></script><script src="assets/directory.js?v=1.0.4" defer></script><script src="assets/presence.js?v=1.0.4" defer></script><script src="assets/podcast-library.js?v=1.2.0-dev1" defer></script><script src="assets/episode-actions.js?v=1.2.0-dev1" defer></script><script src="assets/podcast-filter-controls.js?v=0.9.2" defer></script><script src="assets/podcast-discovery.js?v=1.0.4" defer></script><script src="assets/podcast-tools.js?v=1.2.0-dev3" defer></script><script src="assets/podcasts.js?v=1.4.0" defer></script><script src="assets/navigation.js?v=1.1.0-dev2" defer></script><script src="assets/stats.js?v=1.3.0" defer></script><script src="assets/home.js?v=1.3.0" defer></script>
<?php endif; ?><?php require __DIR__.'/includes/legal.php'; ?></body></html>


