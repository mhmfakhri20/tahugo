# syntax=docker/dockerfile:1

# -----------------------------------------------------------------------------
# base: PHP 8.4 + Nginx (serversideup) + ekstensi tambahan
# - pdo_mysql & pdo_pgsql sudah bawaan image; diverifikasi di bawah.
# - gd wajib untuk phpoffice/phpspreadsheet (maatwebsite/excel) & gambar demo.
# - bcmath wajib untuk perhitungan qty desimal (app/Support/Qty.php).
# -----------------------------------------------------------------------------
FROM serversideup/php:8.4-fpm-nginx AS base

USER root
RUN install-php-extensions gd bcmath \
    && php -m | grep -qix 'pdo_mysql' \
    && php -m | grep -qix 'pdo_pgsql' \
    && php -m | grep -qix 'gd' \
    && php -m | grep -qix 'bcmath'
USER www-data

WORKDIR /var/www/html

# -----------------------------------------------------------------------------
# vendor: dependency Composer. Dibutuhkan juga oleh build Vite karena
# resources/css/app.css meng-import vendor/livewire/flux/dist/flux.css
# dan men-scan template Blade di vendor (@source).
# -----------------------------------------------------------------------------
FROM base AS vendor

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --no-interaction \
    --no-progress

# -----------------------------------------------------------------------------
# assets: build Vite (output ke public/build)
# -----------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor

RUN npm run build

# -----------------------------------------------------------------------------
# app: image final
# -----------------------------------------------------------------------------
FROM base AS app

ENV AUTORUN_ENABLED=true \
    PHP_OPCACHE_ENABLE=1 \
    LOG_CHANNEL=stderr

COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

RUN composer install \
    --no-dev \
    --optimize-autoloader \
    --prefer-dist \
    --no-interaction \
    --no-progress

EXPOSE 8080
