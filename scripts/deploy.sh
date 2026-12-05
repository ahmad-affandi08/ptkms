#!/usr/bin/env bash
# Deploy ke VPS. Dijalankan DI SERVER dari /var/www/kms-website, idealnya di latar belakang supaya tahan koneksi SSH putus:
#   ssh root@<vps> 'cd /var/www/kms-website && git pull --ff-only && nohup bash scripts/deploy.sh >/var/log/kms-deploy.log 2>&1 &'
#   ssh root@<vps> 'tail -f /var/log/kms-deploy.log'     # berhenti dengan "SELESAI" atau "GAGAL"
# Urutan: cadangan database, mode pemeliharaan, kode, dependensi, build, migrasi, cache, layanan, situs hidup lagi.
# Bila ada langkah gagal, situs DIBIARKAN dalam mode pemeliharaan (jangan melayani kode setengah jadi) dan pesannya jelas di log.
set -Eeuo pipefail
cd "$(dirname "$0")/.."

log() { printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }
fail() { log "GAGAL di baris $1. Situs masih dalam mode pemeliharaan; perbaiki lalu jalankan 'php artisan up'."; exit 1; }
trap 'fail $LINENO' ERR

APP_USER=www-data
php_as() { sudo -u "$APP_USER" php artisan "$@"; }

log "Cadangan database"
mkdir -p /root/backups
FILE=/root/backups/kms_website-pre-deploy-$(date +%Y%m%d-%H%M%S).sql.gz
DBU=$(grep ^DB_USERNAME= .env | cut -d= -f2-); DBP=$(grep ^DB_PASSWORD= .env | cut -d= -f2-); DBN=$(grep ^DB_DATABASE= .env | cut -d= -f2-)
MYSQL_PWD="$DBP" mysqldump -u"$DBU" --single-transaction --routines "$DBN" 2>/dev/null | gzip > "$FILE"
gzip -t "$FILE"; log "  $(ls -l "$FILE" | awk '{print $5}') byte: $FILE"

log "Mode pemeliharaan"
php artisan down --retry=60 >/dev/null

log "Kode"
git pull --ff-only | tail -1
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php

log "Dependensi PHP"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction 2>&1 | tail -1

log "Dependensi dan build frontend (JS + SSR)"
npm ci --no-audit --no-fund 2>&1 | tail -1
# Build yang gagal harus menghentikan deploy: tanpa ini situs naik dengan PHP baru tetapi aset lama atau setengah jadi.
BUILD_LOG=$(mktemp)
if ! npm run build:ssr >"$BUILD_LOG" 2>&1; then tail -25 "$BUILD_LOG"; false; fi
grep -E "built in" "$BUILD_LOG" | tail -2 || true
test -s public/build/manifest.json
test -s bootstrap/ssr/app.js
rm -f "$BUILD_LOG"

log "Migrasi dan izin"
php artisan migrate --force 2>&1 | tail -3
php artisan access:sync | tail -1

log "Cache dan layanan"
chown -R "$APP_USER":"$APP_USER" bootstrap/cache storage
php_as optimize:clear >/dev/null
php_as optimize >/dev/null
php artisan queue:restart >/dev/null
php artisan inertia:stop-ssr 2>&1 | tail -1 || true
systemctl reload php8.3-fpm

log "Situs hidup lagi"
php artisan up

sleep 4
supervisorctl status
# Situs sudah hidup: bila bukan 200 (atau pengalihan), laporkan GAGAL supaya tidak terbaca selesai.
url="$(grep ^APP_URL= .env | cut -d= -f2-)"
code="$(curl -s -o /dev/null -w '%{http_code}' "$url")"
printf '  %s -> %s\n' "$url" "$code"
case "$code" in 2*|3*) ;; *) log "GAGAL: $url membalas $code setelah deploy. Periksa storage/logs/laravel-*.log."; exit 1 ;; esac
log "SELESAI: $(git log --oneline -1)"
