# Development image for the Laravel API and React portals.
# Production image (Octane, OPcache, built assets) is finalised in the release sprint.
FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql zip pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --prefer-dist
COPY . .
RUN composer dump-autoload --optimize

EXPOSE 8000
# 3D models and past papers can be large uploads
RUN printf "upload_max_filesize=100M\npost_max_size=110M\nmemory_limit=512M\n" > /usr/local/etc/php/conf.d/uploads.ini

# Website pictures uploaded in the page builder are served from public/storage (Sprint 8B).
CMD ["sh", "-c", "php artisan storage:link --force >/dev/null 2>&1; exec php artisan serve --host=0.0.0.0 --port=8000"]
