#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-only
set -euo pipefail
cd "$(dirname "$0")"
shasum -a 256 -c SHA256SUMS
root="/Applications/MAMP/htdocs/radio-app"
php="/Applications/MAMP/bin/php/php8.3.30/bin/php"
[[ -d "$root" && -x "$php" ]] || { echo "[ERROR] No se encontró MAMP con PHP 8.3.30."; exit 1; }
[[ ! -L "$root" && ! -L "$root/car-dev104.php" ]] || { echo "[ERROR] Ruta inesperada."; exit 1; }
for entry in 'includes/auth.php:function radio_csrf' 'includes/accounts.php:function radio_save_listening_point' 'includes/home.php:function sn_home_action' 'includes/podcast-library.php:function radio_saved_podcast' 'includes/proteccion.php:function sn_station' 'includes/podcasts.php:function podcast_cache_file'; do
  file="${entry%%:*}"; signature="${entry#*:}"
  grep -Fq "$signature" "$root/$file" || { echo "[ERROR] Base MAMP incompatible: $file."; exit 1; }
done
"$php" -r 'if(!function_exists("mb_strtolower") || !function_exists("mb_check_encoding")){fwrite(STDERR,"Falta mbstring\n");exit(1);}'
"$php" -l car-dev104.php
if [[ -e "$root/car-dev104.php" ]]; then
  cmp -s car-dev104.php "$root/car-dev104.php" || { echo "[ERROR] Existe otro car-dev104.php: no se sobrescribe."; exit 1; }
else
  (umask 022; set -o noclobber; cat car-dev104.php > "$root/car-dev104.php")
fi
cmp -s car-dev104.php "$root/car-dev104.php"
echo "[OK] Endpoint experimental independiente, sin modificar la web anterior."
echo "[OK] APK de prueba Sintonauta AUTO DEV 1.0.4. No sustituye a la oficial."
echo "[OK] Para retirarlo, elimina solo $root/car-dev104.php tras comprobar que sigue siendo idéntico."
