<?php
declare(strict_types=1);

const RADIO_ACTIVE_SECONDS = 300;
const RADIO_DEFAULT_CAPACITY = 25;

function radio_presence(string $token, ?string $participant, ?int $newLimit = null): array
{
    $dir = dirname(RADIO_ACCOUNTS_FILE);
    $file = $dir.'/presencia.php';
    $lock = @fopen($dir.'/presencia.lock', 'c');
    if (!$lock) throw new RadioAccountError('No se pudo consultar el aforo.', 503);
    try {
        if (!flock($lock, LOCK_EX)) throw new RadioAccountError('No se pudo consultar el aforo.', 503);
        $state = ['limit'=>RADIO_DEFAULT_CAPACITY, 'sessions'=>[]];
        if (is_file($file)) {
            $raw = @file_get_contents($file);
            $state = is_string($raw) && str_starts_with($raw, RADIO_PRIVATE_PREFIX)
                ? json_decode(substr($raw, strlen(RADIO_PRIVATE_PREFIX)), true) : null;
            if (!is_int($state['limit'] ?? null) || !is_array($state['sessions'] ?? null))
                throw new RadioAccountError('No se pudo leer el aforo de Sintonauta.', 503);
        }
        $old = $state;
        $now = time();
        foreach ($state['sessions'] as $id=>$row) {
            if ($row['last'] <= $now - RADIO_ACTIVE_SECONDS) unset($state['sessions'][$id]);
        }
        // Un navegador puede pasar del acceso de invitado a una cuenta con la misma plaza.
        unset($state['sessions'][$token]);
        $people = array_fill_keys(array_column($state['sessions'], 'who'), true);
        if ($participant !== null) {
            if (!isset($people[$participant]) && count($people) >= $state['limit'])
                throw new RadioAccountError('El aforo está completo. Vuelve a intentarlo en unos minutos.', 429);
            $state['sessions'][$token] = ['who'=>$participant, 'last'=>$now];
            $people[$participant] = true;
        }
        if ($newLimit !== null) {
            if ($newLimit < count($people)) throw new RadioAccountError('El límite debe cubrir a las personas que están dentro.', 409);
            $state['limit'] = $newLimit;
        }
        if ($state !== $old && !radio_write_file($file, RADIO_PRIVATE_PREFIX.json_encode($state, JSON_THROW_ON_ERROR)))
            throw new RadioAccountError('No se pudo guardar el aforo. Revisa los permisos de datos-radio.', 503);
        $members = count(array_filter(array_keys($people), static fn($key)=>str_starts_with($key, 'u:')));
        return ['total'=>count($people), 'members'=>$members, 'guests'=>count($people)-$members, 'limit'=>$state['limit']];
    } finally { fclose($lock); }
}

function radio_seat(?array $user, ?int $limit = null): array
{
    $token = $_SESSION['seat'] ??= bin2hex(random_bytes(16));
    $counts = radio_presence($token, $user ? 'u:'.$user['id'] : 'g:'.$token, $limit);
    $_SESSION['seat_seen'] = time();
    return $counts;
}
