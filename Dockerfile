# FrankenPHP is PHP with a web server (Caddy) built in, so the app is one container.
FROM dunglas/frankenphp:php8.4

RUN install-php-extensions intl opcache pcntl pdo_pgsql zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Reads the address files for app:load-addresses.
COPY --from=duckdb/duckdb:2.0.0 /duckdb /usr/local/bin/duckdb

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/angel-tree.ini"

WORKDIR /app

# Install packages before copying the code, so Docker can reuse this step when only code changed.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan filament:upgrade \
    && php artisan storage:link --force \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy

USER www-data

ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
