# stage 1 (base)
FROM dunglas/frankenphp:1.13.5-php8.4-bookworm AS base

RUN install-php-extensions pdo_mysql redis rdkafka pcntl opcache intl zip

WORKDIR /app

RUN useradd -m app

# stage 2 (Vendor)
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY backend/composer.json backend/composer.lock ./

RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY backend/ ./

RUN composer dump-autoload --optimize --no-dev

# stage 3 (Assets)
FROM base AS assets

COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY backend/package.json backend/package-lock.json ./

RUN npm ci

COPY --from=vendor /app ./

RUN npm run build

# stage 4 (Runtime)
FROM base AS runtime

RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini

COPY --from=vendor /app /app
COPY --from=assets /app/public/build ./public/build
COPY --from=vendor /app/vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/.

RUN chown -R app:app /app/storage /app/bootstrap/cache /config /data
USER app

EXPOSE 8000

HEALTHCHECK --interval=45s --timeout=3s --start-period=20s --retries=3 CMD curl -fsS http://127.0.0.1:8000/up || exit 1

CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000"]
