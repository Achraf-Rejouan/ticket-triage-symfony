# syntax=docker/dockerfile:1

FROM php:8.3-cli

# pdo_pgsql is the database driver, intl and zip are used by the tooling,
# opcache keeps the runtime close to a real deployment.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev \
        libpq-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install intl opcache pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dev dependencies stay in the image so `composer test` can run inside the
# app container against the real PostgreSQL service (see README).
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-progress

COPY . .
# Symfony's runtime requires a .env file to exist. The image derives it from
# the committed example; real environment variables from Compose win over it.
RUN cp .env.example .env \
    && composer dump-autoload --optimize --no-interaction

EXPOSE 8080
