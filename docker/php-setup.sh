#!/bin/sh
# Rozšíření PHP a Apache nad oficiálním image php:8.6-apache (Debian 13). Používá ho vývojový image
# (docker/Dockerfile) i produkční (Dockerfile v kořeni), takže obě prostředí mají stejné knihovny.
#
# Imagick (ImageMagick 7 + libheif) převádí nahrané fotky HEIC/HEIF, AVIF a WebP na JPG/PNG – aplikace si podporu
# zjišťuje za běhu (App\Application\Upload\UploadFormats), bez Imagicku nabídne jen formáty, které umí GD.
# Vydaný imagick 3.8.x se s PHP 8.6 nezkompiluje (XtOffsetOf), proto pevný commit z větve master;
# po vydání verze s podporou PHP 8.6 nahradit tagem.
set -eux

IMAGICK_REF="${IMAGICK_REF:-6e058f221ce6e51173608b99da6e47e45b621934}"

# kompilátory a hlavičky po sestavení pryč (produkční image je nepotřebuje, vývojový si je pro pcov doinstaluje)
RUNTIME_PACKAGES="apache2 ca-certificates curl unzip libmagickwand-7.q16-10 libmagickcore-7.q16-10-extra libheif-plugin-libde265 libheif-plugin-aomdec"

apt-get update
# běhové knihovny (zůstávají): ImageMagick 7 s kodeky HEIC (libde265) a AVIF (aom)
apt-get install -y --no-install-recommends \
	libmagickwand-7.q16-10 libmagickcore-7.q16-10-extra libheif-plugin-libde265 libheif-plugin-aomdec \
	unzip
# kompilace imagick (po sestavení se odebere)
apt-get install -y --no-install-recommends libmagickwand-7.q16-dev $PHPIZE_DEPS

# ostatní rozšíření přes docker-php-extension-installer (GD s JPEG, PNG, WebP, AVIF a FreeType)
install-php-extensions bcmath exif gd intl mbstring pdo_mysql zip

mkdir -p /tmp/imagick
curl -fsSL "https://github.com/Imagick/imagick/archive/${IMAGICK_REF}.tar.gz" | tar xz -C /tmp/imagick --strip-components=1
docker-php-ext-install -j"$(nproc)" /tmp/imagick
rm -rf /tmp/imagick

# úklid jako v oficiálním image: ponechat jen balíčky se sdílenými knihovnami rozšíření a PHP (ldd) a běhové
# balíčky výše (kodeky ImageMagicku a libheif se načítají až za běhu, ldd je nenajde)
apt-mark auto '.*' > /dev/null
# shellcheck disable=SC2086
apt-mark manual $RUNTIME_PACKAGES > /dev/null
find /usr/local -type f -executable -exec ldd '{}' ';' 2>/dev/null \
	| awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
	| sort -u | xargs -r dpkg-query --search 2>/dev/null | grep -v "^diversion " | cut -d: -f1 | sort -u \
	| xargs -r apt-mark manual > /dev/null
apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false
rm -rf /var/lib/apt/lists/*

# ImageMagick zpracovává nedůvěryhodné soubory: povolit jen formáty, které aplikace převádí (HEIC/HEIF/AVIF/WebP
# → JPEG/PNG), bez delegátů (Ghostscript, …) a čtení souborů přes @cesta; limity proti pixel flood (stejné nastavuje
# i ImagickImageConverter). Nahrazuje výchozí „otevřenou“ politiku Debianu.
cat > /etc/ImageMagick-7/policy.xml <<'POLICY'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE policymap [
<!ELEMENT policymap (policy)*>
<!ATTLIST policymap xmlns CDATA #FIXED "">
<!ELEMENT policy EMPTY>
<!ATTLIST policy xmlns CDATA #FIXED "">
<!ATTLIST policy domain NMTOKEN #REQUIRED>
<!ATTLIST policy name NMTOKEN #IMPLIED>
<!ATTLIST policy pattern CDATA #IMPLIED>
<!ATTLIST policy rights NMTOKEN #IMPLIED>
<!ATTLIST policy stealth NMTOKEN #IMPLIED>
<!ATTLIST policy value CDATA #IMPLIED>
]>
<policymap>
	<policy domain="resource" name="memory" value="256MiB"/>
	<policy domain="resource" name="map" value="512MiB"/>
	<policy domain="resource" name="disk" value="1GiB"/>
	<policy domain="resource" name="area" value="50MP"/>
	<policy domain="resource" name="width" value="12KP"/>
	<policy domain="resource" name="height" value="12KP"/>
	<policy domain="resource" name="list-length" value="32"/>
	<policy domain="resource" name="time" value="60"/>
	<policy domain="delegate" rights="none" pattern="*"/>
	<policy domain="path" rights="none" pattern="@*"/>
	<policy domain="coder" rights="none" pattern="*"/>
	<policy domain="coder" rights="read|write" pattern="{HEIC,HEIF,AVIF,WEBP,PNG,JPEG,JPG}"/>
</policymap>
POLICY

# kontrola: aplikace by bez nich nenastartovala, Imagick musí umět aspoň HEIC
php -m | grep -qx imagick
php -r 'exit(in_array("HEIC", Imagick::queryFormats(), true) ? 0 : 1);'
# politika platí: SVG/MVG (ImageTragick) se nečte
php -r 'try { (new Imagick)->readImageBlob("<svg xmlns=\"http://www.w3.org/2000/svg\"/>"); exit(1); } catch (ImagickException) { exit(0); }'
for ext in bcmath gd intl mbstring pdo_mysql zip; do php -m | grep -qx "$ext"; done

# Apache: DocumentRoot z proměnné VHOST_PATH (www/), mod_rewrite pro www/.htaccess
a2enmod rewrite headers expires
cat > /etc/apache2/sites-available/000-default.conf <<'EOF'
<VirtualHost *:80>
	ServerName default
	DocumentRoot ${VHOST_PATH}

	<Directory />
		Options FollowSymLinks
		AllowOverride None
		Require all denied
	</Directory>

	<Directory ${VHOST_PATH}>
		AllowOverride All
		Require all granted
	</Directory>

	<FilesMatch "^\.ht">
		Require all denied
	</FilesMatch>

	ErrorLog ${APACHE_LOG_DIR}/error.log
	CustomLog ${APACHE_LOG_DIR}/access.log combined
	DirectoryIndex index.php index.html
</VirtualHost>
EOF
