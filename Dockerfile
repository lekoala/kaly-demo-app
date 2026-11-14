FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_pgsql zip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress

COPY . .
COPY Caddyfile /etc/frankenphp/Caddyfile
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction

ENV SERVER_NAME=:8080
EXPOSE 8080
