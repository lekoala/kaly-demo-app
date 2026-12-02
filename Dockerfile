FROM dunglas/frankenphp:1-php8.4 AS base

RUN install-php-extensions pdo_pgsql zip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

FROM base AS dev

# Development-only: the profiler sends Excimer samples to Buggregator.
RUN install-php-extensions excimer sockets

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --no-interaction --no-progress

COPY . .
COPY Caddyfile /etc/frankenphp/Caddyfile
RUN composer dump-autoload --no-interaction

FROM base AS prod

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress

COPY . .
COPY Caddyfile /etc/frankenphp/Caddyfile
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction

ENV SERVER_NAME=:8080
EXPOSE 8080
