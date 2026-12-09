# syntax=docker/dockerfile:1.7

# ==============================================================================
# Stage 1: Production PHP Dependencies (cached by composer.json / composer.lock)
# ==============================================================================
FROM composer:2 AS composer-deps

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY app ./app
COPY database ./database
RUN composer dump-autoload \
    --no-dev \
    --optimize \
    --no-scripts

# ==============================================================================
# Stage 2: Frontend TypeScript Check & Production Asset Build (Vite 8 + Vue 3)
# ==============================================================================
FROM node:22-alpine AS frontend-build

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY tsconfig.json vite.config.js ./
COPY resources ./resources
COPY public ./public

RUN npm run typecheck && npm run build

# ==============================================================================
# Stage 3: Production PHP 8.3-FPM Runtime (Alpine, Non-Root UID 1000)
# ==============================================================================
FROM php:8.3-fpm-alpine AS app

WORKDIR /var/www/html

# Install runtime shared libs & build PHP extensions (PG16 + MySQL8 compatible)
RUN apk add --no-cache \
        libpq \
        oniguruma \
        icu-libs \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        postgresql-dev \
        oniguruma-dev \
        icu-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        bcmath \
        opcache \
        intl \
    && apk del .build-deps \
    && rm -rf /tmp/* /var/cache/apk/*

# Configure OPcache and non-root PHP-FPM pool (strip root-only user/group directives)
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/php/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf
RUN sed -i '/^user =/d; /^group =/d' /usr/local/etc/php-fpm.d/www.conf

# Create non-root user (UID/GID 1000)
RUN addgroup -g 1000 -S appgroup \
    && adduser -u 1000 -S appuser -G appgroup

# Copy application source, Composer vendor, and compiled Vite static assets
COPY --chown=appuser:appgroup . ./
COPY --from=composer-deps --chown=appuser:appgroup /app/vendor ./vendor
COPY --from=frontend-build --chown=appuser:appgroup /app/public/build ./public/build

# Snapshot built public assets so shared Nginx volume always stays synced on rebuilds
RUN cp -a /var/www/html/public /opt/public-dist \
    && chown -R appuser:appgroup /opt/public-dist

# Prepare writable Laravel runtime directories & discover packages
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R appuser:appgroup storage bootstrap/cache

# Entrypoint script (normalize line endings for cross-OS builds)
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

USER appuser

RUN php artisan package:discover --ansi

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["php-fpm", "-F"]
