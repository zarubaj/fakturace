# CLAUDE.md

Fakturace pro OSVČ a firmy (právnické osoby). Architektura: `docs/tech/architektura.md`, rozhodnutí: `docs/adr`. V repozitáři je jen technická
a uživatelská dokumentace (`docs/tech`, `docs/adr`, `docs/user`), žádná zadání, todo ani interní reporty.

## Prostředí

Jen Docker (na hostu nic): `docker compose exec -u www-data app …` nebo `make`. Web za Traefikem
(`https://fakturace.<DEV_DOMAIN>`, doména v `.env`), MySQL 8.4 služba `mysql`. Po změně slovníků `lang/`
nebo konfigurace smazat `var/temp/cache`.

```bash
make check                  # vše jako CI (musí být zelené)
make test                   # unit + integrační (DB fakturace_test_N)
make e2e                    # Playwright (app-e2e, DB fakturace_e2e, čas 1. 3. 2026)
make docs                   # screenshoty docs/user + kontrola odkazů
```

## Pravidla

- Vrstvy: `Model` (doména, bez frameworku) ← `Application` (use case = třída, vstup pole + `Shape`, výstup DTO)
  ← `Infrastructure` / `Presentation` / `Adapter`. Hlídá PHPat (`tests/Architecture/LayerRules.php`).
- Nová funkce = služba v `Application` + záznam v `app/Adapter/Api/ApiOperations.php` (REST + MCP + OpenAPI)
  + presenter/šablona + test + dokumentace (`docs/user`, `docs/tech`).
- Peníze jen `Brick\Money`, výpočty jen `DocumentCalculator`; čas jen z `Clock`.
- Zamčený doklad (odeslaný e-mailem / ručně označený / importovaný, nebo stornovaný) je neměnný (entita, listener,
  triggery); vystavený nezamčený jde upravit, číslo, řada a VS nikdy. PDF šablony verzované `app/Presentation/Pdf/v<N>`.
- E-maily přes rozhraní `Application\Mail\Mailer` (SMTP per firma, v testech `CollectingMailer`, vývoj a E2E Mailpit).
- Všechny texty přes translátor (`lang/*.cs.neon`), hlídá `tests/Unit/TranslationTest.phpt`.
- `declare(strict_types=1)`, tabulátory, komentáře a commity česky (bez atribučních řádků); commit jen na pokyn.
- UI ověřit v prohlížeči (Playwright) a ověřený scénář zapsat jako test do `tests/e2e/specs`.
