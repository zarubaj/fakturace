# Testování

```bash
make check   # lint, PHPStan level 8 + pravidla vrstev (PHPat), coding standard, unit + integrační testy, TS + ESLint
make test    # jen unit + integrační testy
make e2e     # Playwright proti app-e2e (DB fakturace_e2e se před během vytvoří z migrací + seed)
make docs    # screenshoty nápovědy (tests/e2e/screenshots.spec.ts) + kontrola odkazů v docs/
```

## Unit (`tests/Unit`, Nette Tester, bez DB)

`DocumentCalculatorTest` (HALF_UP, 3 desetinná místa, zaokrouhlení ±), `NumberFormatTest`, `NumberAllocatorTest`
(čítač v paměti: přelom roku, zpětné datování, ruční číslo, navázání), `SpaydBuilderTest`, `MoneyFormatterTest`,
`DocumentStateMachineTest`, `TaxYearCalculatorTest` (závazné příklady A–E na korunu, bonus, smíšený rok, § 6/§ 10,
23 %, stropy, poměrný rok), `LegislationTest` (výběr k datu, `supersedes`, „platí dál“, integrita souborů, vzorce =
publikované hodnoty), `AboStatementParserTest` (hlavička, znaménka podle kódu účtování vč. storna, protiúčet
a kód banky z pole KS, cp1250 i UTF-8, zpráva 078, více výpisů, chyby s číslem řádku, autodetekce), `IsdocParserTest`
(hlavička, strany, položky, zaokrouhlení, platba, ISDOCX, ZIP přes registr, DTD/XML/měna/datum/číslo), `ZipReaderTest` (limit z rozbalených bajtů,
podvržené velikosti v centrálním adresáři), `OutboundGuardTest` (privátní a vyhrazené sítě, výjimky z konfigurace
i ENV, `REGISTRATION_ENABLED`), `HttpsRouterTest` (HTTP → 308 na HTTPS, nedůvěryhodná proxy, `APP_HTTPS`),
`PdfFilenameTest` (bezpečný název PDF z čísla dokladu), `CnbExchangeRatesTest` (lístek ČNB, kurz za množství, cache,
výpadek služby; `MockHttpClient`), `HttpCimdFetcherTest` (metadata OAuth klienta: jen HTTPS a stejný host i po
přesměrování, limit 64 kB, JSON, privátní sítě), `TranslationTest` (nepřeložené texty v Latte, chybějící klíče a kódy chyb).

## Pokrytí kódu

Vývojový image (`docker/Dockerfile`) má pcov, ve výchozím stavu vypnutý (`pcov.enabled=0`, testy tak neběží pomaleji).
Měření (neběžet souběžně s E2E – sdílí MySQL a při zátěži padají časové limity):

```bash
docker compose exec -u www-data app sh -c 'FAKTURACE_TEST_RUN=$(date +%s) vendor/bin/tester -C -p php \
  -d pcov.enabled=1 -d pcov.directory=/var/www/html/app -j 4 --coverage var/coverage.html --coverage-src app tests/Unit tests/Integration'
```

Měří jen unit a integrační testy; prezentační vrstvu (`app/Presentation`) pokrývají E2E scénáře, které se neměří.
Měření nespouštějte souběžně s E2E – pod zátěží padají E2E na timeout.

## Integrační (`tests/Integration`, MySQL)

Každé vlákno Testeru má DB `fakturace_test_<N>` vytvořenou z migrací (`tests/Toolkit/TestContainer.php`),
pevný čas (`FixedClock`, posun `set()` / `travelTo()`) a falešný CIMD fetcher. Testy se izolují tenanty (každý si zakládá účet).

| Test | Pokrývá |
| --- | --- |
| `InvoiceFlowTest` | výchozí číselníky, číslování (2611000001/2, 2511…, ruční 2611000050 → 51), snapshot, hash, neměnnost po odeslání 409, platby, storno, audit |
| `MailTest` | SMTP firmy (heslo šifrované, nikdy v DTO), šablony a zástupné symboly, odeslání s PDF (`CollectingMailer`) → zámek, selhání SMTP bez zámku, úprava vystaveného neodeslaného dokladu (nové PDF, hash), odemknutí, obnovení dodavatele, storno šablona, REST a scopes `mail:*`, duplicity (otisk, okno, uvolnění po selhání SMTP, 409) |
| `TenantIsolationTest` | dva účty, sdílené kontakty firem účtu, 404 mimo tenant |
| `ImmutabilityTest` | Doctrine listener a MySQL triggery |
| `ConcurrencyTest` | 4 souběžné procesy → 4 různá čísla |
| `PdfTest` | náležitosti PDF (pdftotext), QR/SPAYD, regenerace `--missing` se shodným textem, náhled s vodoznakem |
| `OAuthTest` | Auth Code + PKCE (registrovaný i CIMD klient), allowlist / bez přihlášení → invalid_client bez stažení metadat, scope → 403, odvolání, rotace, revoke |
| `ContractTest` | koncept → vystavení → platba přes službu, REST a MCP se shodným výsledkem; problem+json, idempotence; MCP session vázaná na principal (cizí token → 404) |
| `TaxOverviewTest` | příjmy z plateb vs. obrat z faktur, storno, profil a poměrný rok, odhad, snapshot a přepočet, rok bez parametrů, izolace, REST/MCP a scopes `tax:*` |
| `DocumentImportTest` | migrace ISDOC: náhled bez zápisu, import ZIP (snapshoty ze zdroje, zaokrouhlení, kontakty, navázání řady, původní soubor, PDF, hash), chyby dokladů, duplicity, neměnnost, izolace, REST/MCP a scopes |
| `BankStatementTest` | import ABO, deduplikace, automatické párování (jen s `pairing_enabled`), kandidáti, ruční přiřazení na více faktur a zrušení, ignorování, dodatečné párování, chyby účtu/formátu, izolace, REST/MCP a scopes `bank:*` |
| `AccountTest` | `user:add`, přihlášení, rate limit, změna hesla |
| `CompanySettingsTest` | číselné řady (validace, úprava, navázání na předchozí systém, smazání nepoužité / odmítnutí použité, náhled čísla), jednotky, způsoby úhrady (jediný výchozí), štítky faktury, sazby DPH k datu, odhlášení ze všech zařízení |
| `ConsoleCommandsTest` | `recurring:run` (den vystavení, opakovaný běh, chyba šablony = návratový kód 1), `pdf:regenerate`, `company:create`, `oauth:client-create` |

## E2E (`tests/e2e`, Playwright)

Instance `app-e2e` (bez Tracy, `config/e2e.neon`, čas 1. 3. 2026). Scénáře: registrace a výchozí číselníky,
přihlášení/odhlášení, „zůstat přihlášen“, koncept se 3 položkami a živý součet, vystavení a PDF (pdfjs),
navazující číslo, faktura z předchozího roku, částečná platba / doplatek / smazání, storno, validace, přepnutí
firmy a izolace, OAuth souhlas a odvolání, CIMD mimo allowlist i bez přihlášení (nejdřív přihlášení), Daňový přehled (příjmy a limity, profil, výsledek,
vedlejší činnost, ostatní příjmy, odhad, stav k, parametry roku, rok bez parametrů), Banka (import výpisu ABO
s automatickým párováním, filtr, ruční přiřazení, platba z výpisu na faktuře, duplicity, ignorování, chybný soubor),
Migrace (náhled a import ISDOC, převzatá faktura s původním souborem a PDF, duplicity, navázání řady),
Finance (`specs/finance.spec.ts`: kategorie a skupiny, kategorie na faktuře, faktura v EUR, účty kontaktu a pokladna,
přijatý doklad s DPH a přílohou, účtenka, import přijaté faktury, doklad z odchozí platby, zařazení pohybu a pravidla,
příjmy a výdaje s exportem CSV/PDF),
ARES (kontakt, registrace, inline odběratel; fixtury `tests/Fixtures/ares`), TOTP (zapnutí, druhý krok, záložní kód,
vypnutí) a passkey (potvrzení heslem, virtuální authenticator Chromia, `specs/security.spec.ts` běží v plném Chromiu – viz
[zabezpeceni-prihlaseni.md](zabezpeceni-prihlaseni.md)).

V GitHub Actions běží job `e2e` se stejnými kontejnery jako `make e2e` (`docker/docker-compose.ci.yml`, profil `e2e`:
`app-e2e`, Mailpit, Playwright) – aplikace na `http://app-e2e` (stejný secure context pro WebAuthn), DB `fakturace_e2e`.
Screenshoty nápovědy jdou jen do artefaktů (`SCREENSHOT_DIR`), `docs/user/screenshots` se v CI nemění.

Fixture výpisů a dokladů jsou **vymyšlené** (jména, účty, částky) – `tests/Fixtures/bank/abo-mbank.gpc`,
`tests/Fixtures/isdoc/` (ISDOC, ISDOCX, ZIP exportu, `prijata-faktura-dph.isdoc`), `tests/Fixtures/attachments/`
(fiktivní PDF faktury dodavatele), kopie pro Playwright
v `tests/e2e/fixtures/` (kontejner vidí jen `tests/e2e`). Reálné výpisy do repozitáře nepatří. `reset-db.php` zakládá dva demo účty: `demo@example.invalid` bez dokladů (E2E scénáře, prázdné obrazovky) a
`demo-historie@example.invalid` s historií za 12 měsíců (faktury, výdaje, platby) – na něm vznikají screenshoty
přehledů v nápovědě (přijaté doklady, příjmy a výdaje, peněžní deník, pravidla, zařazené pohyby). Kurzy ČNB jsou v testech
i E2E pevné (`Tests\Toolkit\FixtureExchangeRates`: EUR 25, USD 23); bankovní pohyb bez souboru výpisu založí
`Scenario::bankTransaction()`.

Každý scénář ověřený ručně (Playwright MCP / screenshot) má skončit jako test v `tests/e2e/specs`.
