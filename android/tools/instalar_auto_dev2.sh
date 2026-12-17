#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-only
set -euo pipefail
cd "$(dirname "$0")"
shasum -a 256 -c SHA256SUMS
root="/Applications/MAMP/htdocs/radio-app"
php="/Applications/MAMP/bin/php/php8.3.30/bin/php"
[[ -d "$root" && -x "$php" ]] || { echo "[ERROR] No se encontró MAMP con PHP 8.3.30."; exit 1; }
[[ ! -L "$root" && ! -L "$root/car-dev.php" ]] || { echo "[ERROR] Ruta inesperada."; exit 1; }
for entry in 'includes/auth.php:function radio_csrf' 'includes/accounts.php:function radio_save_listening_point' 'includes/home.php:function sn_home_action' 'includes/podcast-library.php:function radio_saved_podcast' 'includes/proteccion.php:function sn_station' 'includes/podcasts.php:function podcast_audio_https_candidate'; do
  file="${entry%%:*}"; signature="${entry#*:}"
  grep -Fq "$signature" "$root/$file" || { echo "[ERROR] Base MAMP incompatible: $file."; exit 1; }
done
"$php" -l car-dev.php
if [[ -e "$root/car-dev.php" ]]; then
  cmp -s car-dev.php "$root/car-dev.php" || { echo "[ERROR] Ya existe otro car-dev.php; no se sobrescribe."; exit 1; }
else
  # noclobber protects a concurrently created file.
  (umask 022; set -o noclobber; cat car-dev.php > "$root/car-dev.php")
fi
cmp -s car-dev.php "$root/car-dev.php"
echo "[OK] Endpoint experimental instalado. No se ha modificado la web original."
echo "[OK] Para retirarlo, elimina solo $root/car-dev.php tras comprobar que sigue siendo idéntico."
echo "[OK] APK de prueba independiente: Sintonauta-AUTO-DEV-1.0.3-dev2.apk"
