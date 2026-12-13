FROM php:8.4-cli-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev libonig-dev libpq-dev libxml2-dev libzip-dev unzip \
    && docker-php-ext-install bcmath curl dom mbstring pdo_pgsql xml zip \
    && rm -rf /var/lib/apt/lists/*
RUN printf 'post_max_size=32M\nupload_max_filesize=32M\nmemory_limit=256M\nmax_execution_time=60\n' > /usr/local/etc/php/conf.d/pc-monitor.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 8000
CMD ["sh", "-c", "php artisan migrate --force && php artisan db:seed --force && php artisan serve --host=0.0.0.0 --port=8000"]
