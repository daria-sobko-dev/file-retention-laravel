# syntax=docker/dockerfile:1

FROM composer:2 AS composer

# ---------- PHP-FPM app image (also used by the worker, scheduler and migrate services) ----------
FROM php:8.4-fpm-alpine AS app

# pdo_mysql: MySQL. sockets: required by php-amqplib (RabbitMQ). pcntl: lets queue:work stop gracefully.
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql sockets pcntl \
    && apk del .build-deps

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

# Dependencies first, so code changes don't invalidate this layer.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
RUN cp .env.example .env \
    && composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache .env

COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/entrypoint

USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- nginx with the public/ assets baked in ----------
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
