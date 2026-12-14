<?php
declare(strict_types=1);

require_once __DIR__.'/runtime.php';
if (!defined('RADIO_SAVED_FILE')) $config = radio_bootstrap();
const RADIO_FILE_HEADER = "<?php exit; ?>\n";

function radio_custom_id(mixed $id): bool
{
    return is_string($id) && preg_match('/^rb-[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $id) === 1;
}

function radio_legacy_dial(array $builtins): array
{
    if (!is_file(RADIO_SAVED_FILE)) return $builtins;
    $contents = @file_get_contents(RADIO_SAVED_FILE);
    if (!is_string($contents) || !str_starts_with($contents, RADIO_FILE_HEADER)) {
        throw new RuntimeException('No se pudieron leer las emisoras guardadas. Revisa la carpeta datos-radio.');
    }
    $data = json_decode(substr($contents, strlen(RADIO_FILE_HEADER)), true);
    if (!is_array($data)) throw new RuntimeException('No se pudo leer el dial anterior. Revisa la copia de seguridad de datos-radio.');
    return radio_decode_dial($data, $builtins);
}

function radio_decode_dial(mixed $data, array $builtins): array
{
    if ($data === null) return $builtins;
    $invalid = 'No se pudo leer el dial. Revisa la copia de seguridad de datos-radio.';
    if (!is_array($data)) throw new RuntimeException($invalid);
    $defaults = array_column($builtins, null, 'id');
    // 0.3.0 stored only additions. Its empty list still means the original dial.
    $legacy = array_is_list($data);
    $rows = $legacy ? $data : ($data['stations'] ?? null);
    if ((!$legacy && ($data['format'] ?? null) !== 2) || !is_array($rows) || !array_is_list($rows)) {
        throw new RuntimeException($invalid);
    }
    $dial = $legacy ? $defaults : [];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row['id'] ?? null) || !in_array($row['category'] ?? '', RADIO_CATEGORIES, true)) {
            throw new RuntimeException($invalid);
        }
        $id = $row['id'];
        if (isset($defaults[$id])) {
            $s = $defaults[$id];
            $s['category'] = $row['category'];
        } else {
            if (!radio_custom_id($id) || !isset($row['name'], $row['region'], $row['short'], $row['url'],
                $row['type'], $row['color'], $row['tag'], $row['logo'], $row['web'], $row['codec'], $row['kbps'],
                $row['bitrate_note'], $row['aliases'])) throw new RuntimeException($invalid);
            $s = $row;
        }
        $dial[$id] = $s;
    }
    return array_values(array_filter($dial, static fn($s) => radio_public_url($s['url'], true) !== ''));
}

function radio_pack_dial(array $stations, array $builtins): array
{
    $originals = array_column($builtins, 'id', 'id');
    return ['format'=>2, 'stations'=>array_map(static fn($s) => isset($originals[$s['id']])
        ? ['id'=>$s['id'], 'category'=>$s['category']] : $s, $stations)];
}

function radio_dial(array $builtins): array
{
    $user = radio_listener();
    return radio_with_alternates(radio_decode_dial($user['dial'], $builtins), $builtins);
}

function radio_with_alternates(array $dial, array $builtins): array
{
    // Un dial antiguo puede guardar la misma señal oficial con un ID del directorio.
    $sources = [];
    foreach ($builtins as $station) {
        if (empty($station['alternate']['url'])) continue;
        $sources[$station['url']] = $station['alternate'];
        $sources[$station['alternate']['url']] = ['url'=>$station['url'], 'type'=>$station['type']];
    }
    foreach ($dial as $i => $station) {
        if (isset($sources[$station['url']])) $dial[$i]['alternate'] = $sources[$station['url']];
    }
    return $dial;
}

function radio_edit_dial(string $action, string $id, array $builtins, ?array $candidate, string $anchor = '', string $side = ''): array
{
    return radio_edit_listener(static function (array &$user) use ($action,$id,$builtins,$candidate,$anchor,$side): array {
        $previous = radio_decode_dial($user['dial'], $builtins);
        $byId = array_column($previous, null, 'id');
        $originalIds = array_column($builtins, 'id', 'id');
        $selected = $id;
        $error = null;
        switch ($action) {
            case 'add':
                $existing = isset($byId[$id]) ? $id : null;
                if ($existing === null && $candidate && !isset($originalIds[$id])) {
                    $existing = radio_existing_id($candidate, radio_known_stations($previous));
                }
                if ($existing !== null) $selected = $existing;
                elseif ($candidate !== null) $byId[$id] = $candidate;
                else throw new OutOfBoundsException('Esta señal ya no figura en el directorio. Repite la búsqueda.');
                break;
            case 'remove':
                unset($byId[$id]);
                break;
            case 'move':
                if (!isset($byId[$id], $byId[$anchor])) {
                    $error = 'El dial ha cambiado en otra sesión. Ya ves el orden actual.';
                    break;
                }
                $moving = $byId[$id];
                unset($byId[$id]);
                $position = array_search($anchor, array_keys($byId), true) + ($side === 'after' ? 1 : 0);
                $ordered = array_values($byId);
                array_splice($ordered, $position, 0, [$moving]);
                $byId = array_column($ordered, null, 'id');
                break;
            default:
                throw new InvalidArgumentException('Operación desconocida.');
        }
        $stations = array_values($byId);
        $changed = $stations !== $previous;
        if ($changed) $user['dial'] = radio_pack_dial($stations, $builtins);
        return ['stations'=>$stations, 'selected'=>$selected, 'changed'=>$changed, 'error'=>$error];
    });
}

function radio_order_controls(string $name): void
{
    ?>
  <div class="station-order" role="group" aria-label="<?=e('Ordenar '.$name)?>">
    <button type="button" data-step="previous" aria-label="<?=e('Mover '.$name.' una posición antes')?>" title="Mover antes"><span aria-hidden="true">←</span></button>
    <button type="button" class="station-handle" aria-label="<?=e('Mover '.$name.' con las flechas del teclado o arrastrando')?>" title="Arrastrar para mover"><span class="grip-icon" aria-hidden="true"></span></button>
    <button type="button" data-step="next" aria-label="<?=e('Mover '.$name.' una posición después')?>" title="Mover después"><span aria-hidden="true">→</span></button>
  </div>
    <?php
}

function radio_collection_search(bool $podcasts, int $total): void
{
    $query = $podcasts ? 'pod-query' : 'station-search';
    $grid = $podcasts ? 'podcast-catalog' : 'station-list';
    $dialog = $podcasts ? 'pod-picker' : 'directory-dialog';
    $noun = $podcasts ? 'podcast' : 'emisora';
    ?>
    <div class="search-box">
      <div class="search-heading">
        <label for="<?=$query?>">Buscar <?=$noun?></label>
        <span id="<?=$podcasts ? 'pod-count' : 'results-count'?>" class="collection-count" role="status"><?= $total ?> de <?= $total ?> <?= $podcasts ? 'podcasts' : 'emisoras' ?></span>
        <button type="button" id="<?=$podcasts ? 'pod-order' : 'dial-order-toggle'?>" class="quiet collection-order" aria-pressed="false" aria-controls="<?=$grid?>">
          <span class="grip-icon" aria-hidden="true"></span><span class="order-label" id="<?=$podcasts ? 'pod-order-label' : 'dial-order-label'?>">Ordenar</span>
        </button>
      </div>
      <div class="dial-input-row">
        <input id="<?=$query?>" type="search" placeholder="<?=$podcasts ? 'Nombre o temática' : 'Nombre o estilo…'?>" autocomplete="off">
        <button type="button" id="<?=$podcasts ? 'pod-add' : 'directory-open'?>" class="collection-add" aria-haspopup="dialog" aria-controls="<?=$dialog?>"><span aria-hidden="true">＋</span> Añadir <?=$noun?></button>
      </div>
    </div>
    <?php
}

function radio_card(array $s, bool $editable = true): void
{
    $description = implode(' · ', array_filter([$s['tag'], $s['region']], 'strlen'));
    ?>
<article class="station" data-id="<?=e($s['id'])?>" style="--station:<?=e($s['color'])?>">
  <button type="button" class="station-play" aria-label="<?=e((isset($s['policy'])?($s['policy']==='web'?'Abrir web oficial de ':'Suspendida · '):'Escuchar ').$s['name'])?>" aria-pressed="false">
    <span class="station-logo logo-frame"><span class="logo-fallback"><?=e($s['short'])?></span><?php if ($s['logo']): ?><img class="station-image" data-station-art="<?=e($s['logo'])?>" alt="" width="84" height="84" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?></span>
    <strong><?=e($s['name'])?></strong><span class="tag"><?=e($description)?></span>
    <span class="station-meta"><span><?=e($s['category'])?></span><span class="bitrate" title="<?=e($s['bitrate_note'])?>"><?=e(isset($s['policy'])?($s['policy']==='web'?'Web oficial ↗':'Suspendida'):radio_quality($s))?></span></span>
  </button>
  <?php if ($editable): ?><button type="button" class="station-remove" aria-label="<?=e('Quitar '.$s['name'].' del dial')?>" title="Quitar del dial"><span aria-hidden="true">×</span></button>
  <?php radio_order_controls($s['name']); endif; ?>
</article>
    <?php
}

function radio_dial_view(array $stations): array
{
    ob_start();
    $stations=array_map('sn_station',$stations);foreach ($stations as $s) radio_card($s);
    return ['stations'=>$stations, 'cards'=>ob_get_clean()];
}

function radio_directory_response(string $action, string $method, array $builtins): array
{
    if ($action === 'state' && $method === 'GET') return radio_dial_view(radio_dial($builtins));
    if ($action === 'refresh' && $method === 'GET') {
        $snapshot = radio_catalog(true);
        return ['fresh'=>time() - $snapshot['updated'] < RADIO_DIRECTORY_TTL];
    }
    if ($action === 'search' && $method === 'GET') {
        $q = $_GET['q'] ?? '';
        $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if (!is_string($q) || !preg_match('/^.{0,80}$/usD', $q) || $offset === false) throw new InvalidArgumentException('La búsqueda admite hasta 80 caracteres.');
        $known = radio_known_stations(radio_dial($builtins));
        return radio_search(radio_catalog(false), $q, $offset, $known, $builtins, ($_GET['all'] ?? '') === '1');
    }
    if (in_array($action, ['add','remove','move'], true) && $method === 'POST') {
        $originals = array_column($builtins, null, 'id');
        $validId = static fn($value): bool => is_string($value) && (isset($originals[$value]) || radio_custom_id($value));
        $id = $_POST['id'] ?? '';
        if (!$validId($id)) throw new InvalidArgumentException('Emisora inválida.');
        $anchor = $side = '';
        $candidate = null;
        if ($action === 'move') {
            $anchor = $_POST['anchor'] ?? '';
            $side = $_POST['side'] ?? '';
            if (!$validId($anchor) || $anchor === $id || !in_array($side, ['before','after'], true)) {
                throw new InvalidArgumentException('Selecciona otra emisora como destino.');
            }
        }
        if ($action === 'add') {
            $category = $_POST['category'] ?? '';
            if (!in_array($category, RADIO_CATEGORIES, true)) throw new InvalidArgumentException('Selecciona una categoría del dial.');
            if (isset($originals[$id])) {
                $candidate = $originals[$id];
                $candidate['category'] = $category;
            } else {
                $s = radio_catalog(false)['stations'][$id] ?? null;
                if ($s && !radio_public_url($s['url'], true)) throw new InvalidArgumentException('Esta señal solo ofrece HTTP y no está disponible en el dial.');
                if ($s) $candidate = radio_custom_station($s, $category);
            }
        }
        $result = radio_edit_dial($action, $id, $builtins, $candidate, $anchor, $side);
        if ($result['error'] !== null) http_response_code(409);
        $result['stations'] = radio_with_alternates($result['stations'], $builtins);
        return radio_dial_view($result['stations']) + $result;
    }
    if (!in_array($action, ['search','refresh','state','add','remove','move'], true)) throw new OutOfBoundsException('Operación desconocida.');
    header('Allow: '.(in_array($action, ['search','refresh','state'], true) ? 'GET' : 'POST'));
    throw new BadMethodCallException('Método no permitido.');
}
