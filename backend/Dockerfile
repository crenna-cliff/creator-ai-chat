# syntax=docker/dockerfile:1
# Build context is the repository root:  docker build -f backend/Dockerfile -t creator-ai-chat:local .

FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY backend/ ./
RUN composer dump-autoload --no-dev --no-scripts --optimize

FROM node:24-slim AS web
ENV CI=1 EXPO_NO_TELEMETRY=1
WORKDIR /mobile
COPY mobile/package.json mobile/package-lock.json ./
RUN npm ci
COPY mobile/ ./
RUN npx expo export --platform web

FROM dunglas/frankenphp:1-php8.5-trixie@sha256:0b21a2960d1a2e146d283f1e3ee7ef64b3c27781e372f13457f1c41d2419be75 AS base
RUN install-php-extensions pdo_pgsql pcntl
ENV SERVER_NAME=:8080 \
    CADDY_GLOBAL_OPTIONS="admin off"
WORKDIR /app

FROM base AS dev
RUN install-php-extensions zip \
    && echo 'memory_limit=1G' > "$PHP_INI_DIR/conf.d/zz-memory.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY backend/ ./
RUN composer dump-autoload --optimize

FROM base AS runtime
RUN apt-get update \
    && apt-get purge -y autoconf dpkg-dev file g++ gcc make pkg-config re2c libc-dev libc6-dev linux-libc-dev \
    && apt-get upgrade -y \
    && rm -rf /var/lib/apt/lists/*
RUN useradd --system --uid 10001 --user-group --no-create-home app \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data/caddy /config/caddy
COPY --chown=app:app backend/ ./
COPY --chown=app:app --from=vendor /app/vendor ./vendor
COPY --chown=app:app --from=web /mobile/dist ./public
RUN chown -R app:app storage bootstrap/cache
USER app
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up || exit 1
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
