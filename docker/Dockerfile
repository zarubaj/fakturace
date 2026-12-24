# Vývojový a CI image: PHP 8.6 + Apache (mod_php) z oficiálního php:8.6-apache, viz docs/tech/provoz.md.
# Rozšíření (vč. Imagick s HEIC/AVIF/WebP) doplní php-setup.sh – stejně jako v produkčním Dockerfile.
# Navíc proti produkci: Composer, pdftotext (testy PDF), klient MySQL, pcov (měření pokrytí, ve výchozím stavu vypnutý).
ARG PHP_IMAGE=php:8.6-apache
FROM ${PHP_IMAGE}

# kontrolní součet: release asset jde v GitHubu nahradit, skript běží při buildu jako root
ADD --chmod=0755 --checksum=sha256:2f9a863fcf606b8180893334724f6bd5cb1581fbbe168d433432334d250b3161 https://github.com/mlocati/docker-php-extension-installer/releases/download/2.13.4/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php-setup.sh /usr/local/bin/fakturace-php-setup
RUN chmod +x /usr/local/bin/fakturace-php-setup && fakturace-php-setup

# vydaný pcov 1.0.12 se s PHP 8.6 nezkompiluje (INI_BOOL) – commit z větve develop
ARG PCOV_REF=3795c08561d69ca7f55f693492de59a65a6a182d
RUN apt-get update \
	&& apt-get install -y --no-install-recommends poppler-utils mariadb-client git $PHPIZE_DEPS \
	&& mkdir -p /tmp/pcov && curl -fsSL "https://github.com/krakjoe/pcov/archive/${PCOV_REF}.tar.gz" | tar xz -C /tmp/pcov --strip-components=1 \
	&& docker-php-ext-install /tmp/pcov && rm -rf /tmp/pcov \
	&& echo 'pcov.enabled=0' > /usr/local/etc/php/conf.d/zz-pcov.ini \
	&& apt-get purge -y --auto-remove $PHPIZE_DEPS && rm -rf /var/lib/apt/lists/*

COPY apache.conf /etc/apache2/conf-enabled/zz-app.conf
COPY php.ini /usr/local/etc/php/conf.d/zz-dev.ini

ENV TZ=Europe/Prague \
	VHOST_PATH=/var/www/html/www

ARG UID=1000
ARG GID=1000
RUN groupmod -o -g "${GID}" www-data \
	&& usermod -o -u "${UID}" -g "${GID}" -d /var/www www-data \
	&& mkdir -p /var/www/.composer \
	&& chown -R www-data:www-data /var/www

WORKDIR /var/www/html
