# syntax=docker/dockerfile:1
# Produkční image Fakturace (PHP 8.6 + Apache) z oficiálního php:8.6-apache; rozšíření vč. Imagicku (převod fotek
# HEIC/AVIF/WebP) doplní docker/php-setup.sh stejně jako ve vývojovém image (docker/Dockerfile).
# Build v CI (GitHub Actions .github/workflows/ci.yml → ghcr.io); spuštění přes docker compose nebo Docker Swarm:
# docs/tech/nasazeni.md, docker/docker-compose.production.example.yml, docker/docker-stack.example.yml.
# Režimy kontejneru (web, migrate, scheduler, console): docker/entrypoint.sh.

ARG PHP_IMAGE=php:8.6-apache
ARG NODE_IMAGE=node:24-alpine

# --- PHP s rozšířeními (základ vendor i produkce) ------------------------------------------------------
FROM ${PHP_IMAGE} AS base
# kontrolní součet: release asset jde v GitHubu nahradit, skript běží při buildu jako root
ADD --chmod=0755 --checksum=sha256:2f9a863fcf606b8180893334724f6bd5cb1581fbbe168d433432334d250b3161 https://github.com/mlocati/docker-php-extension-installer/releases/download/2.13.4/install-php-extensions /usr/local/bin/
COPY docker/php-setup.sh /usr/local/bin/fakturace-php-setup
RUN chmod +x /usr/local/bin/fakturace-php-setup && fakturace-php-setup

# --- závislosti PHP bez dev balíčků ---------------------------------------------------------------
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY app app
COPY migrations migrations
RUN composer dump-autoload --no-dev --optimize

# --- frontend (Vite) – Tailwind hledá třídy i v Latte šablonách ---------------------------------------
FROM ${NODE_IMAGE} AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js tsconfig.json eslint.config.js ./
RUN npm ci --no-audit --no-fund
COPY assets assets
COPY app/Presentation app/Presentation
RUN npm run build && test -f www/build/.vite/manifest.json

# --- produkce --------------------------------------------------------------------------------------------
FROM base AS production
ARG APP_VERSION=dev
LABEL org.opencontainers.image.title="Fakturace" org.opencontainers.image.version="${APP_VERSION}"

# TRUSTED_PROXIES: rozsah IP reverzní proxy (config/docker.neon); výchozí prázdné = žádné proxy se nevěří,
# bez výchozí hodnoty by %env.TRUSTED_PROXIES% dal null a kontejner by nenastartoval (kontrola konzole v CI)
ENV VHOST_PATH=/var/www/html/www \
	APP_CONFIG=config/docker.neon \
	NETTE_DEBUG=0 \
	APP_VERSION=${APP_VERSION} \
	TZ=Europe/Prague \
	TRUSTED_PROXIES=

COPY docker/php.production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/apache.production.conf /etc/apache2/conf-enabled/zz-app.conf
COPY docker/entrypoint.sh /usr/local/bin/fakturace-entrypoint

WORKDIR /var/www/html
COPY --from=vendor /app/vendor vendor
COPY composer.json ./
COPY app app
COPY bin bin
COPY config config
COPY lang lang
COPY migrations migrations
COPY www www
COPY --from=assets /app/www/build www/build

# perzistentní data: var/storage (PDF), config/keys (OAuth), var/log; ostatní var/ je dočasné
RUN rm -f config/local.neon \
	&& mkdir -p var/log var/temp var/sessions var/storage var/mcp-sessions config/keys \
	&& chown -R www-data:www-data var config/keys \
	&& chmod 700 config/keys \
	&& chmod +x /usr/local/bin/fakturace-entrypoint bin/console

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
	CMD curl -fsS -o /dev/null http://localhost/prihlaseni || exit 1

ENTRYPOINT ["fakturace-entrypoint"]
CMD ["apache2-foreground"]
