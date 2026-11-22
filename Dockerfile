# syntax=docker/dockerfile:1

FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

COPY . .

RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci

COPY . .

RUN npm run build

FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        bind9-utils \
        curl \
        gosu \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl opcache pdo_mysql zip \
    && a2enmod headers remoteip rewrite \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

COPY deploy/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/php/php.ini /usr/local/etc/php/conf.d/zz-cachecool.ini
COPY deploy/entrypoint.sh /usr/local/bin/cachecool-entrypoint

RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        public/static \
        templates \
    && rm -f public/storage public/template-assets \
    && ln -s ../storage/app/public public/storage \
    && ln -s ../templates public/template-assets \
    && chmod +x /usr/local/bin/cachecool-entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache public/static

EXPOSE 80

ENTRYPOINT ["cachecool-entrypoint"]
CMD ["apache2-foreground"]
