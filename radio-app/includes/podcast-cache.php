<?php
declare(strict_types=1);
require_once __DIR__.'/directory.php';

// Una actualización por fuente. Los lectores concurrentes pueden usar la copia anterior.
function podcast_cached_source(string $file, callable $fetch, int $ttl, ?int $format = null): array
{
    $read = static function() use ($file): ?array {
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw,true) : null;
        return is_array($data) ? $data : null;
    };
    $fresh = static fn(?array $data): bool => $data !== null && ($format===null || ($data['format'] ?? 0)===$format)
        && time()-(int)($data['fetched'] ?? 0)<$ttl;
    $cached = $read();
    if ($fresh($cached)) return $cached;
    $lock = @fopen($file.'.lock','c');
    try {
        if ($lock) {
            if ($cached!==null && !flock($lock,LOCK_EX|LOCK_NB)) {
                $cached['stale']=true;
                return $cached;
            }
            if ($cached===null && !flock($lock,LOCK_EX)) throw new RuntimeException('No se pudo abrir la caché del podcast.');
            $saved = $read();
            if ($fresh($saved)) return $saved;
            $cached = $saved ?? $cached;
        }
        try {
            $data=$fetch();
            $data['fetched']=time(); $data['stale']=false;
            if ($lock) radio_write_file($file,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
            return $data;
        } catch (Throwable $err) {
            if ($cached === null) throw $err;
            $cached['stale']=true;
            return $cached;
        }
    } finally { if ($lock) fclose($lock); }
}
