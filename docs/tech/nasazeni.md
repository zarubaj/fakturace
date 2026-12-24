# Nasazení přes Docker (image z GitHub Container Registry)

GitHub Actions (`.github/workflows/ci.yml`) testují každý push a pull request; po zelených testech sestaví
produkční image (`Dockerfile` v kořeni: PHP 8.6 + Apache, composer bez dev balíčků, sestavený frontend, opcache bez
kontroly souborů) a nahrají ho do GitHub Container Registry:

```
ghcr.io/zarubaj/fakturace:<tag>
```

| Tag | Kdy vzniká |
| --- | --- |
| `1.2.0`, `1.2`, `1`, `latest` | vydání = git tag `v1.2.0` (`latest` je vždy poslední vydaná verze) |
| `edge` | push do výchozí větve (vývojový stav, ne pro produkci) |
| `<short sha>` | každý build (přesná verze pro rollback) |

Vydání: `git tag v1.2.0 && git push origin v1.2.0`. Nasazení (compose, Swarm, vlastní pipeline) pak bere konkrétní
verzi – doporučeno `1.2.0` (nebo `1.2` pro opravné verze), ne `latest`.

## GitHub Actions

Spouští se při push do `master`/`main`, u pull requestů, tagů `v*.*.*` a ručně. Žádné tajné proměnné nejsou potřeba –
push do registry používá `GITHUB_TOKEN` s oprávněním `packages: write`; akce jsou připnuté na SHA commitu
a aktualizuje je Dependabot (`.github/dependabot.yml`, i Composer, npm a Docker).

| Job | Obsah |
| --- | --- |
| `php` | vývojový image z `docker/Dockerfile` (UID/GID runneru), služby z `docker/docker-compose.ci.yml` (MySQL 8.4 na tmpfs), `composer install`, lint, PHPStan, phpcs, unit + integrační testy; JUnit a logy v artefaktu `php-tests` |
| `frontend` | Node 24: `npm ci`, ESLint, `npm run build` (tsc + Vite); `www/build` jako artefakt pro `e2e` |
| `e2e` | `app-e2e` + Mailpit + Playwright 1.66 (`docker compose --profile e2e`), reset DB `fakturace_e2e`; HTML report, trace a screenshoty v artefaktu `e2e` |
| `docker-image` | jen push (ne PR) po zelených `php` a `e2e`: build `--target production`, kontrola `bin/console list`, push do `ghcr.io/zarubaj/fakturace` |

Cache vrstev je v GitHub Actions cache (`type=gha`, zvlášť vývojový a produkční image). Nový balíček v GHCR je
soukromý – pro `docker pull` bez přihlášení ho po prvním vydání nastavte jako veřejný (GitHub → Packages →
fakturace → Package settings → Change visibility).

Totéž lze spustit lokálně (viz hlavička `docker/docker-compose.ci.yml`):

```bash
export HOST_UID=$(id -u) HOST_GID=$(id -g)
docker compose -f docker/docker-compose.ci.yml build app
cp config/ci.neon config/local.neon
docker compose -f docker/docker-compose.ci.yml run --rm app sh -c 'composer install && composer check'
```

### Vlastní nasazovací pipeline

Repozitář aplikace nasazení neřeší – vydává jen image. Nasazení na vlastní infrastrukturu (GitLab CI, Ansible …)
patří do samostatného (soukromého) repozitáře se stackem, secrets a proměnnými: nová verze = změna tagu image
v tomto repozitáři (ručně, nebo automaticky Renovate / Dependabot sledující tagy `ghcr.io/zarubaj/fakturace`),
pipeline pak provede `docker stack deploy` (viz [Docker Swarm](#docker-swarm)).

## Image a rozšíření PHP

Oba image (produkční `Dockerfile`, vývojový `docker/Dockerfile`) vychází z oficiálního `php:8.6-apache` (Debian 13)
a rozšíření doplní společný skript `docker/php-setup.sh`: bcmath, exif, gd (JPEG, PNG, WebP, AVIF, FreeType), intl,
mbstring, pdo_mysql, zip přes [docker-php-extension-installer](https://github.com/mlocati/docker-php-extension-installer)
a Imagick (ImageMagick 7 s kodeky libheif – HEIC/HEIF, AVIF, WebP) ze zdrojů. Vydané imagick 3.8.x a pcov 1.0.12 se
s PHP 8.6 nezkompilují, proto jsou připnuté commity (`IMAGICK_REF`, `PCOV_REF`) – po vydání nových verzí nahradit tagy.
Kompilátory a hlavičky skript po sestavení odebere. Aplikace si za běhu zjistí, co knihovny umí, a podle toho přijme
nahrané fotky ([prijate-doklady.md](prijate-doklady.md#formáty-nahrávaných-souborů)); na serveru bez Imagicku tak
jen nenabídne HEIC. Jiný základ: `--build-arg PHP_IMAGE=…` (musí to být Debian s Apache a `docker-php-ext-*`).

## Režimy kontejneru

Image spouští `docker/entrypoint.sh`; režim určuje příkaz (CMD, `command:` v compose / stacku):

| Příkaz | Co dělá |
| --- | --- |
| *(výchozí)* `apache2-foreground` | web: práva svazků, klíče OAuth poprvé vygeneruje (jen když chybí `oauth-private.key`), migrace DB při `RUN_MIGRATIONS=1` (čeká na MySQL až `DB_WAIT_TRIES` × 2 s), Apache |
| `migrate` | jen migrace DB a konec – krok pipeline před nasazením, víc replik webu (`RUN_MIGRATIONS=0`) |
| `scheduler` | plánovač bez Apache: `recurring:run` hned po startu a pak každých `SCHEDULER_INTERVAL` s (výchozí 3600; běh je idempotentní a dožene zmeškané dny); potřebuje stejné klíče jako web |
| `console <příkaz> …` | `bin/console` jako `www-data`, např. `docker run --rm … console user:add --account=1 --email=…` |

Hesla jde předat souborem (Docker secrets): `DB_PASSWORD_FILE=/run/secrets/…`, stejně `DB_HOST_FILE`, `DB_NAME_FILE`,
`DB_USER_FILE` (načte je `App\Bootstrap`, takže platí i pro `docker exec … bin/console`; přímo nastavená neprázdná
proměnná má přednost).

## Klíče

`config/keys` obsahuje `oauth-private.key` a `oauth-public.key` (podpis tokenů OAuth) a `oauth-encryption.key`
(šifrování hesel SMTP firem, klíčů TOTP, hesla mezi kroky registrace a autorizačních kódů a refresh tokenů OAuth). **Ztráta šifrovacího klíče = nečitelná hesla SMTP a TOTP
všech uživatelů**, proto klíče patří do perzistentního místa a do záloh. Compose je drží ve svazku `keys` (vygeneruje
je první start), ve Swarmu jako secrets – vygenerovat jednou předem:

```bash
mkdir keys && docker run --rm -v "$PWD/keys:/var/www/html/config/keys" -e DB_HOST=x -e DB_NAME=x -e DB_USER=x \
  -e DB_PASSWORD=x ghcr.io/zarubaj/fakturace:1.2.0 console oauth:keys
sudo chown -R "$(id -u):$(id -g)" keys      # soubory vzniknou jako www-data (uid 33), práva 0600
```

Soubory `keys/` pak uložte do zálohy (trezor hesel) – secrets ze Swarmu zpět nevytáhnete.

## Spuštění na serveru (docker compose)

Potřeba: Docker s Compose v2.

```bash
mkdir -p /srv/fakturace && cd /srv/fakturace

# docker-compose.yml a .env ze šablon v repozitáři
curl -fsSL -o docker-compose.yml  "https://raw.githubusercontent.com/zarubaj/fakturace/master/docker/docker-compose.production.example.yml"
curl -fsSL -o .env                "https://raw.githubusercontent.com/zarubaj/fakturace/master/docker/production.env.example"

# image, doména a hesla do .env
sed -i "s|^FAKTURACE_IMAGE=.*|FAKTURACE_IMAGE=ghcr.io/zarubaj/fakturace|; s|^FAKTURACE_TAG=.*|FAKTURACE_TAG=1.2.0|" .env
sed -i "s|^APP_HOST=.*|APP_HOST=fakturace.example.cz|" .env
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -base64 24 | tr -d '/+=')|" .env
sed -i "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(openssl rand -base64 24 | tr -d '/+=')|" .env

docker compose pull
docker compose up -d
docker compose ps                         # app: healthy
```

Aplikace běží na `http://<server>:8080` (`APP_PORT`). Do provozu patří za reverzní proxy s TLS – buď vlastní
(pak `TRUSTED_PROXIES` = IP / rozsah proxy), nebo Traefik (varianta B v `docker-compose.yml`: smazat `ports`,
odkomentovat sítě a labely, nastavit `APP_HOST` a `TRUSTED_PROXIES` na rozsah sítě `traefik`).
Bez správného `TRUSTED_PROXIES` aplikace za proxy nepozná HTTPS (odkazy a OAuth metadata by vedly na `http://`).
Aplikace běží jen přes HTTPS (`APP_HTTPS`, výchozí zapnuto): požadavek po HTTP dostane 308 na `https://`. Když proxy
posílá `X-Forwarded-Proto: https`, ale není v `TRUSTED_PROXIES`, aplikace nepřesměruje (smyčka) – nastavte
`TRUSTED_PROXIES`. Healthcheck image (`curl http://localhost/prihlaseni`) bere 308 jako úspěch.

### Externí MySQL

Databáze mimo Docker (VM, spravovaná služba): v `docker-compose.yml` smazat službu `mysql`, `depends_on` a svazek
`mysql-data`, v `.env` nastavit `DB_HOST` (a `DB_NAME`, `DB_USER`, `DB_PASSWORD`). Na serveru MySQL 8.4 předem:

```sql
CREATE DATABASE fakturace CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'fakturace'@'10.0.0.%' IDENTIFIED BY '…';   -- rozsah adres uzlů s aplikací
GRANT ALL PRIVILEGES ON fakturace.* TO 'fakturace'@'10.0.0.%';
SET PERSIST log_bin_trust_function_creators = 1;          -- triggery neměnnosti dokladů (viz níže)
```

Spojení jde na port 3306 (jiný port: přimontovaný `config/local.neon`).

## Docker Swarm

Šablona `docker/docker-stack.example.yml`: web (`app`) a plánovač (`scheduler`) ze stejného image, externí MySQL,
heslo DB a klíče jako Docker secrets (`uid: "33"` = `www-data`, `mode: 0400`), Traefik v Swarmu přes `deploy.labels`
(externí overlay síť `proxy`, certresolver upravit podle vlastního Traefiku).

```bash
printf '%s' "$DB_PASSWORD" | docker secret create fakturace_db_password -
docker secret create fakturace_oauth_private keys/oauth-private.key      # klíče viz výše
docker secret create fakturace_oauth_public keys/oauth-public.key
docker secret create fakturace_oauth_encryption keys/oauth-encryption.key
docker node update --label-add fakturace=true <uzel>

export FAKTURACE_IMAGE=ghcr.io/zarubaj/fakturace FAKTURACE_TAG=1.2.0 APP_HOST=fakturace.example.cz \
  DB_HOST=db.example.cz TRUSTED_PROXIES=10.0.1.0/24
docker stack deploy -c docker-stack.yml --with-registry-auth fakturace
docker service ps fakturace_app
```

- **Jedna replika webu** (výchozí): svazky `storage`, `sessions` a `logs` jsou lokální na uzlu s labelem
  `fakturace=true`. Aktualizace `start-first` – nový kontejner provede migrace a převezme provoz až po healthchecku,
  při chybě `rollback`. Starý kontejner mezitím krátce běží nad už migrovaným schématem – před aktualizací se
  změnou schématu zálohujte DB.
- **Víc replik**: `var/storage` a `var/sessions` na sdíleném úložišti (NFS, …), webu `RUN_MIGRATIONS=0`
  a migrace jako krok pipeline před `stack deploy`:
  `docker run --rm -e DB_HOST=… -e DB_NAME=… -e DB_USER=… -e DB_PASSWORD=… ghcr.io/zarubaj/fakturace:1.2.0 migrate`.
- **Plánovač** běží vždy jako jedna replika (`recurring:run` je idempotentní, ale dvě instance by zbytečně soupeřily).
- Konzole: `docker exec -it $(docker ps -qf name=fakturace_app) fakturace-entrypoint console user:add …`
  (nebo `setpriv --reuid=www-data … php bin/console …`).
- Aktualizace: nový `FAKTURACE_TAG` a znovu `docker stack deploy`; rollback = předchozí tag
  (`docker service rollback fakturace_app` jen pokud migrace nezměnily schéma – jinak obnova DB ze zálohy).

### První uživatel

Zaregistrujte se v aplikaci (`/registrace`), nebo z konzole přidejte dalšího člena účtu. Pro uzavřenou instanci
pak nastavte `REGISTRATION_ENABLED=0` – odkaz na registraci zmizí, `/registrace` přesměruje na přihlášení
a další uživatele přidává jen konzole:

```bash
docker compose exec -u www-data app php bin/console user:add --account=1 --email=jan@example.cz
```

### Plánovač

Pravidelné doklady potřebují pravidelný běh `recurring:run`: v compose z cronu hostitele
([provoz.md](provoz.md#plánovač-pravidelných-dokladů)) nebo jako služba se stejným image a `command: scheduler`
(ve Swarmu je ve stacku).

## Proměnné prostředí (`.env`)

| Proměnná | Význam |
| --- | --- |
| `FAKTURACE_IMAGE`, `FAKTURACE_TAG` | image (`ghcr.io/zarubaj/fakturace`) a tag (`1.2.0`, `latest`, short sha) |
| `DB_HOST` | server MySQL (`mysql` = služba v compose, jinak externí) |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | DB aplikace (vytvoří ji kontejner `mysql`); `DB_PASSWORD_FILE` … = ze souboru (secrets) |
| `DB_ROOT_PASSWORD` | root MySQL |
| `APP_PORT` | port na hostu (varianta A) |
| `TRUSTED_PROXIES` | rozsah IP reverzní proxy, např. `172.18.0.0/16`. **Za proxy povinné**: bez něj aplikace nevidí HTTPS (session cookie bez `Secure`) ani IP klienta (limit pokusů přihlášení společný pro všechny); HttpsRouter to jednou zapíše do logu jako varování |
| `APP_HTTPS` | `0` vypne přesměrování HTTP → HTTPS (jen provoz bez TLS, nedoporučeno); výchozí zapnuto – za proxy proto musí sedět `TRUSTED_PROXIES` |
| `REGISTRATION_ENABLED` | `0` vypne veřejnou registraci účtů (nenastavená / prázdná = zapnutá) |
| `OUTBOUND_ALLOWED_NETWORKS` | privátní sítě (CIDR, čárkami), kam smí SMTP firem a stahování CIMD metadat, např. interní SMTP relay `10.0.0.25/32`; výchozí prázdné = privátní a vyhrazené sítě zakázané |
| `APP_HOST` | doména aplikace, víc čárkami (povinné): požadavek s jinou hlavičkou `Host` dostane 421 – absolutní adresy (issuer OAuth, OpenAPI, passkey) se skládají z `Host`, chrání i `/mcp` před DNS rebindingem; `localhost` projde vždy (healthcheck). U varianty B zároveň pravidlo routeru Traefiku |

V kontejneru `app` dále: `RUN_MIGRATIONS` (výchozí `1`), `DB_WAIT_TRIES` (výchozí `30`), `SCHEDULER_INTERVAL`
(režim `scheduler`, výchozí `3600`), `NETTE_DEBUG` (`0`).
Konfigurace aplikace v kontejneru je `config/docker.neon` (hodnoty z proměnných). Jinou DB (externí MySQL,
jiný port) nastavíte proměnnými `DB_*`, případně přimontovaným `config/local.neon`.

**Externí MySQL se zapnutým binlogem** (výchozí stav MySQL 8): první migrace zakládá triggery neměnnosti dokladů
a bez práva SUPER skončí chybou 1419. Před prvním startem jednou jako root (nastavení přežije restart):

```sql
SET PERSIST log_bin_trust_function_creators = 1;
```

Migrace to kontroluje předem a bez tohoto nastavení se zastaví dřív, než cokoli založí.

### Bezpečnostní hlavičky a limity

- Aplikace posílá `Content-Security-Policy` (`config/common.neon`, sekce `http.csp`: skripty jen z vlastního
  originu, žádné inline handlery – akce `data-confirm`, `data-dialog-open` … obsluhuje `assets/js/actions.ts`,
  `frame-ancestors 'none'`), Apache (`www/.htaccess`) `X-Content-Type-Options`, `Referrer-Policy`,
  `Permissions-Policy` a HSTS (při HTTPS i za proxy s `X-Forwarded-Proto: https`); `X-Powered-By` se neposílá.
  Vite dev server potřebuje doplnit CSP v `config/local.neon` (vzor v `config/local.example.neon`).
- Tělo požadavku nejvýš 32 MB (`LimitRequestBody` v `docker/apache*.conf`, aplikace `PsrBridge::MaxBodyBytes`).
- ImageMagick v image má restriktivní `/etc/ImageMagick-7/policy.xml` (`docker/php-setup.sh`): povolené jen
  kodeky HEIC/HEIF/AVIF/WebP/PNG/JPEG, žádné delegáty ani `@soubor`, limity paměti/disku/času; aplikace navíc
  odmítne obrázek nad 50 Mpx nebo 12 000 px na stranu (`ImageConverter::MaxPixels`, `MaxSide`) ještě před dekódováním.
- mPDF nesmí načítat externí zdroje (`MpdfRenderer`: žádné HTTP ani lokální soubory, jen data URI).

## Aktualizace a rollback

```bash
docker compose pull && docker compose up -d                        # nová verze (migrace proběhnou při startu)
FAKTURACE_TAG=1a2b3c4 docker compose up -d                         # konkrétní build / rollback
```

Migrace jsou dopředné – před aktualizací zálohujte DB. Rollback image po migraci, která mění schéma, vyžaduje
obnovu zálohy DB.

## Data a zálohy

| Svazek | Obsah | Záloha |
| --- | --- | --- |
| `mysql-data` | databáze (zdroj pravdy) | **ano** – `docker compose exec mysql mysqldump -uroot -p"$DB_ROOT_PASSWORD" fakturace > zaloha.sql` |
| `storage` | PDF vystavených faktur | ano (jinak obnova `pdf:regenerate --missing`) |
| `keys` | klíče OAuth a šifrovací klíč | **ano** – bez šifrovacího klíče nejdou přečíst hesla SMTP a TOTP (Swarm: secrets, záloha souborů `keys/`) |
| `sessions` | přihlášení uživatelů | ne (po ztrátě se uživatelé přihlásí znovu) |
| `logs` | logy Tracy | ne |

```bash
docker compose exec -u www-data app php bin/console pdf:regenerate --missing
docker compose exec -u www-data app php bin/console document:verify-integrity
docker compose logs -f app
```

## Lokální build image (bez CI)

```bash
docker build --target production -t fakturace:local .
```
