# Provoz a vývojové prostředí

Produkční nasazení z Docker image v GitHub Container Registry (compose, Swarm): [nasazeni.md](nasazeni.md).

Vše běží v Docker Compose (projekt `fakturace`); na hostu se nespouští PHP ani Node.

## Spuštění (vývojový server s Traefikem)

```bash
cp docker/docker-compose.traefik.example.yml docker-compose.yml   # necommitovaný
cp config/local.example.neon config/local.neon                   # necommitovaný
make up          # aplikace + MySQL 8.4, frontend se sestaví, pokud chybí
make install     # composer + npm
make migrate     # migrace DB
make keys        # klíče OAuth do config/keys (RS256 + šifrovací)
make seed        # demo účet demo@example.invalid / demo-heslo-123
```

### Ukázková data (demo účet)

`make seed` (`app:seed`) založí demo účet `demo@example.invalid` / `demo-heslo-123`: firmu s bankovním účtem,
tři kontakty a historii **vystavených faktur s platbami za 20 měsíců zpět** od dneška (ACME měsíčně, Pekárna
U Lípy paušál, občas Petr Svoboda a jednorázoví odběratelé; platby většinou kolem splatnosti, některé pozdě
nebo nadvakrát, poslední měsíce i neuhrazené; jedno storno a jeden koncept) a **výdaje**: přijaté faktury
(hosting, telefon) s úhradami, účtenky za tankování, zálohy na pojistné, výběry z bankomatu a poplatky jako pohyby
na účtu zařazené pravidly plateb, dva pohyby k zařazení a přijatý doklad ke schválení se scanem. Data jsou
deterministická (kromě externích ID pohybů).
Existuje-li účet, příkaz nic nedělá.

```bash
make seed-reset              # demo účet smazat (doklady, platby, PDF, audit, OAuth) a založit znovu
make seed-reset MONTHS=6     # kratší historie; MONTHS=0 = jen účet a kontakty (jako E2E)
make console CMD="app:seed --reset --months=20"
```

Historie vzniká přes aplikační služby (stejná pravidla jako v aplikaci) a hodiny se při tom posouvají na čas
každé události (`TravellingClock` – `SystemClock`/`FixedClock` s `travelTo()`), takže vystavení (`issued_at`,
součást hashe), platby, `created_at` i audit nesou datum „tehdy“. Vystavené doklady jsou neměnné, proto
`--reset` maže demo účet přímo v DB (`DemoSeeder::delete()`) – jen účet demo uživatele a jen pokud v něm
není jiný uživatel. E2E (`tests/e2e/reset-db.php`) zakládá demo účet bez historie.

| Služba | Adresa |
| --- | --- |
| aplikace (PHP 8.6 + Apache, `docker/Dockerfile` nad oficiálním `php:8.6-apache` + Imagick a pcov) | `https://fakturace.${DEV_DOMAIN}` |
| Vite dev server (`make assets-dev`) | `https://fakturace-vite.${DEV_DOMAIN}` |
| MySQL 8.4 (`mysql`, jen v síti projektu) | `mysql:3306`, DB `fakturace`, uživatel `fakturace` |
| E2E (`make e2e`) | `app-e2e` + `playwright`, DB `fakturace_e2e` |

Traefik: externí síť `traefik`, entrypointy `web`/`websecure`, certresolver `letsencrypt` (wildcard `*.${DEV_DOMAIN}`;
`DEV_DOMAIN` v `.env` vedle `docker-compose.yml`, vzor `docker/docker-compose.traefik.example.yml`).
`config/local.neon` obsahuje `http: proxy:` s rozsahem sítě `traefik`, aby Nette vidělo HTTPS.

Parametr `https` (výchozí `true`, `Presentation\Router\HttpsRouter`) přesměruje požadavky po HTTP na `https://`
(308); vývoj běží za Traefikem přes HTTPS, vypnuté je jen v `config/e2e.neon` (E2E po HTTP) a `config/test.neon`.

## E-maily (Mailpit)

Aplikace odesílá e-maily přes SMTP nastavené u každé firmy (Nastavení → E-maily). Ve vývoji
a v E2E je **Mailpit** služba compose (`docker/docker-compose.traefik.example.yml`): SMTP `mailpit:1025` (bez
šifrování), API `http://mailpit:8025` (demo seed ho firmě nastaví), webové rozhraní `https://fakturace-mail.${DEV_DOMAIN}`.
Mailpit je v privátní síti Dockeru, proto `config/dev.neon` a `config/e2e.neon` povolují privátní sítě
v `outbound.allowedNetworks` (jinak odchozí SMTP a CIMD do privátních sítí blokuje `OutboundGuard`).
V CI je Mailpit služba z `docker/docker-compose.ci.yml`. Heslo SMTP je v DB šifrované klíčem `config/keys/oauth-encryption.key` –
po jeho ztrátě je nutné hesla zadat znovu. Podrobně [emaily.md](emaily.md).

## Konfigurace

`config/common.neon` (vše), `services.neon` (služby), `local.neon` (DB, proxy), `dev.neon` (vývoj),
`test.neon` (testy), `e2e.neon` (E2E). Debug (Tracy) zapíná `NETTE_DEBUG=1`.

## Migrace

`make migration` vygeneruje migraci z rozdílu mapování a DB, `make migrate` ji provede. Triggery neměnnosti
`document_item` jsou součástí první migrace (MySQL s `--log-bin-trust-function-creators=1`).

## Soubory a PDF

Úložiště `var/storage/<account_id>/<company_id>/` se **nikdy nemaže**. Zdrojem pravdy je DB – PDF jde kdykoli
vytvořit znovu ze snapshotu dokladu šablonou jeho verze (`app/Presentation/Pdf/v<N>/`):

```bash
bin/console pdf:regenerate --missing          # chybějící soubory (např. po ztrátě úložiště)
bin/console pdf:regenerate --document=42      # vynutí jeden doklad
bin/console document:verify-integrity         # přepočet content_hash vystavených dokladů
```

Změna vzhledu PDF = nová verze adresáře (aktuálně `v3`) a `InvoicePdfService::TemplateVersion`; staré verze zůstávají.
Logo firmy (`<účet>/<firma>/logo/<sha256>.png|jpg`, `CompanyLogoHandler`) se při vystavení uloží k dokladu jako snapshot
(`document.supplier_logo_file_id`, spolu se snapshotem dodavatele); koncept kreslí aktuální logo.
Velikost (`LogoSize`, `company.logo_size` → snapshot `document.supplier_logo_size`) přidává ke stylům šablony
`LatteInvoiceHtmlRenderer`; velká = rozměry šablony, takže starší doklady vyjdou beze změny. Soubory log se
nemažou ani při odebrání – regenerace PDF tak dá shodný dokument.

## Plánovač pravidelných dokladů

Pravidelné doklady ([pravidelne-doklady.md](pravidelne-doklady.md)) vystavuje příkaz `recurring:run` – spouštějte ho
**jednou denně** z cronu hostitele (časně ráno, ať doklady vzniknou v den vystavení):

```bash
# crontab hostitele
15 5 * * * cd /srv/fakturace && docker compose exec -T -u www-data app php bin/console recurring:run
```

Běh je idempotentní (dvojí spuštění téhož dne nic nezdvojí) a dožene zmeškané dny (nejvýše 12 období šablony za běh).
`--date=YYYY-MM-DD` spustí běh k jinému dni (test), `--company=<id>` jen pro jednu firmu. Návratový kód 1 = některá
šablona selhala (chyba je u šablony v UI a v auditu).

## Zálohy

Zálohovat DB (`mysqldump fakturace`) a `var/storage` (PDF lze z DB obnovit, záloha zrychlí obnovu),
`config/keys` (bez klíčů přestanou platit vydané tokeny) a `config/local.neon`.

## Konzole

`user:add --account= --email= [--password=]`, `company:create`, `pdf:regenerate`, `document:verify-integrity`, `recurring:run [--date=] [--company=]`,
`oauth:client:create`, `oauth:keys`, `app:seed [--reset] [--months=20]`, `docs:data-model`, Doctrine `migrations:*`, `orm:validate-schema`.
