# syntax=docker/dockerfile:1
FROM node:22-alpine AS frontend
WORKDIR /var/www/html/packages/Webkul/Admin
COPY packages/Webkul/Admin/package.json packages/Webkul/Admin/package-lock.json ./
ENV PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1
RUN npm ci --no-audit --no-fund
COPY packages/Webkul/Admin/ ./
RUN npm run build

FROM php:8.3-fpm-bookworm AS php-base
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libicu-dev \
        libzip-dev libonig-dev libxml2-dev unzip; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j2 bcmath exif gd intl mbstring opcache pcntl pdo_mysql soap sockets zip; \
    pecl install redis-6.1.0; \
    docker-php-ext-enable redis; \
    rm -rf /var/lib/apt/lists/* /tmp/pear ~/.pearrc
RUN docker-php-ext-install -j2 calendar
WORKDIR /var/www/html

FROM php-base AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer/cache
RUN --mount=type=bind,source=docker/composer-cache,target=/tmp/seed-cache,readonly \
    --mount=type=cache,id=maxobiz-crm-composer,target=/tmp/composer/cache \
    mkdir -p /tmp/composer/cache/files \
    && cp -an /tmp/seed-cache/. /tmp/composer/cache/files/ \
    && composer install --no-dev --no-scripts --no-interaction --prefer-dist --no-autoloader --no-progress
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/ database/
COPY packages/ packages/
COPY public/ public/
COPY resources/ resources/
COPY routes/ routes/
COPY artisan ./
COPY docker/initialize.php docker/initialize.php
COPY docker/require-initialized.sh docker/require-initialized.sh
RUN mkdir -p bootstrap/cache storage/framework/cache storage/framework/views storage/framework/sessions storage/logs storage/app/public \
    && composer dump-autoload --no-dev --no-scripts --optimize \
    && composer check-platform-reqs --no-dev \
    && php artisan package:discover --ansi \
    && rm -rf /tmp/composer

FROM php-base AS app
COPY --from=dependencies --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=frontend --chown=www-data:www-data /var/www/html/public/admin/build/ /var/www/html/public/admin/build/
COPY docker/php.ini /usr/local/etc/php/conf.d/99-crm.ini
RUN set -eux; \
    mkdir -p storage/framework/cache/data storage/framework/views storage/framework/sessions storage/logs storage/app/public bootstrap/cache; \
    ln -s ../storage/app/public public/storage; \
    chown -R www-data:www-data storage bootstrap/cache; \
    test -f public/admin/build/manifest.json
USER www-data
CMD ["php-fpm", "-F"]

FROM nginx:1.28-alpine AS web
COPY --from=app /var/www/html/public/ /var/www/html/public/
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
