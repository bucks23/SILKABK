#!/bin/sh
# Skrip start SILKABK, dijalankan oleh entrypoint serversideup/php
# (/etc/entrypoint.d/) setiap container start, sebelum PHP-FPM + Nginx hidup.
cd /var/www/html || exit 1

if [ -z "$APP_KEY" ]; then
    echo "[silkabk] APP_KEY belum diisi. Buat dengan: php artisan key:generate --show" >&2
    exit 1
fi

# Volume storage bisa kosong saat pertama kali dipasang
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "[silkabk] Menjalankan migration..."
    php artisan migrate --force || exit 1
fi

echo "[silkabk] Cache config, route, view..."
php artisan config:cache || exit 1
php artisan route:cache || exit 1
php artisan view:cache || exit 1

# Pastikan user baca-saja spk_reader (untuk SPK) memakai SPK_READER_PASSWORD terbaru.
# Gagal di sini tidak menghentikan SILKABK.
echo "[silkabk] Menyiapkan user database spk_reader untuk SPK..."
php artisan spk:ensure-reader || echo "[silkabk] PERINGATAN: gagal menyiapkan spk_reader." >&2
