ARG NODE_IMAGE=node:24-bookworm-slim
ARG COMPOSER_IMAGE=composer:2
ARG PHP_IMAGE=php:8.4-apache-bookworm

FROM ${NODE_IMAGE} AS frontend
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN VITE_API_BASE_URL=/ npm run build

FROM ${COMPOSER_IMAGE} AS composer

FROM ${PHP_IMAGE} AS php-base

FROM php-base AS extensions
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j2 bcmath gd pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*

FROM php-base AS php-runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq5 libpng16-16 libjpeg62-turbo libwebp7 libzip4 \
    && rm -rf /var/lib/apt/lists/*
COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/conf.d/docker-php-ext-*.ini /usr/local/etc/php/conf.d/

FROM php-runtime AS dependencies
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-plugins --no-interaction --prefer-dist --no-progress \
    && composer check-platform-reqs --no-dev

FROM php-runtime AS service
WORKDIR /app
COPY --from=dependencies /app/vendor ./vendor
COPY backend/app ./app
COPY backend/bootstrap/app.php backend/bootstrap/providers.php ./bootstrap/
COPY backend/config ./config
COPY backend/database/migrations ./database/migrations
COPY backend/database/seeders ./database/seeders
COPY backend/resources ./resources
COPY backend/routes ./routes
COPY backend/artisan backend/composer.json backend/composer.lock ./
COPY backend/public/index.php backend/public/robots.txt ./public/
COPY --from=frontend /build/dist ./public
COPY deploy/apache-site.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/apache-runtime.conf /etc/apache2/conf-available/navidad.conf
COPY deploy/ports.conf /etc/apache2/ports.conf
COPY deploy/php-production.ini /usr/local/etc/php/conf.d/zz-navidad.ini
RUN a2enmod rewrite headers setenvif \
    && a2enconf navidad \
    && install -d -m 0750 -o www-data -g www-data bootstrap/cache storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs /var/run/apache2 /var/lock/apache2
ENV PORT=10000 APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
USER www-data
RUN php -r 'foreach (["pdo_pgsql","gd","zip","xmlwriter","zlib","sodium","openssl","fileinfo","Zend OPcache"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR, $e.PHP_EOL); exit(1); } }' \
    && apache2ctl configtest
EXPOSE 10000
HEALTHCHECK --interval=30s --timeout=4s --start-period=30s CMD ["php", "/usr/local/bin/navidad-health.php"]
COPY deploy/health.php /usr/local/bin/navidad-health.php
STOPSIGNAL SIGWINCH
CMD ["apache2-foreground"]
