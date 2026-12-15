# syntax=docker/dockerfile:1
#
# Dockerfile produksi SILKABK (Laravel + Inertia + Vue).
# Satu container: PHP-FPM + Nginx (serversideup/php), HTTP di port 8080.
# Build context = root repo:  docker build -f docker/production/Dockerfile .

############################
# 1. Dependensi PHP (Composer)
############################
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
        --no-interaction --no-progress --ignore-platform-reqs
COPY . .
# File dump database hanya untuk image db, jangan ikut ke image aplikasi
RUN rm -f ./*.sql ./*.backup ./*.dump \
    && composer dump-autoload --no-dev --optimize --no-scripts

############################
# 2. Build frontend (Vite + Vue + Tailwind v4)
############################
FROM node:22-alpine AS assets
WORKDIR /app
# Sengaja tanpa package-lock.json: lock yang dibuat di Windows tidak memuat
# binary opsional Linux/musl (rollup, tailwind oxide) sehingga build gagal di Alpine
COPY package.json ./
RUN npm install --no-audit --no-fund
COPY . .
# Tailwind memindai view pagination di vendor
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

############################
# 3. Runtime gabungan (PHP-FPM + Nginx pada port 8080)
############################
FROM serversideup/php:8.2-fpm-nginx

USER root
RUN install-php-extensions pdo_pgsql intl zip opcache

COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-app.ini
# Dijalankan otomatis oleh image setiap container start (migration, cache, spk_reader)
COPY --chmod=755 docker/production/entrypoint.sh /etc/entrypoint.d/60-silkabk.sh
RUN sed -i 's/\r$//' /etc/entrypoint.d/60-silkabk.sh

WORKDIR /var/www/html

# Kode + vendor diambil dari tahap "vendor" (sudah tanpa file dump)
COPY --chown=www-data:www-data --from=vendor /app ./
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

RUN rm -f public/hot \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
                storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 8080
