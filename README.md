# Fakturace

> [!WARNING]
> **Vývojová verze.** Software je ve vývoji a je poskytován „tak, jak je“, bez jakékoli záruky. Může obsahovat
> chyby, měnit se bez předchozího upozornění a není určen k nasazení, na kterém závisí vaše účetnictví nebo
> daňové povinnosti. Autoři nenesou odpovědnost za žádné škody ani jiné následky jeho použití, zejména za správnost
> vystavených dokladů, evidovaných plateb, párování bankovních pohybů a orientačních výpočtů daně a pojistného.
> Za údaje předané úřadům, obchodním partnerům a bankám odpovídá vždy uživatel. Licence: [MIT](LICENSE).

Fakturační aplikace pro OSVČ a firmy (právnické osoby), neplátce, identifikované osoby i plátce DPH: faktura → PDF
s QR platbou → platba. Orientační výpočet daně a pojistného je jen pro OSVČ, u právnické osoby aplikace sleduje výnosy
a limity; podvojné účetnictví nevede. Každá akce stejně přes
web, REST API i MCP server (OAuth 2.1). Multi-tenant (účet → firmy, sdílené kontakty), cizí měny,
přijaté doklady, pravidelné doklady a párování plateb z bankovních výpisů.

PHP 8.6, Nette 3.3, Doctrine ORM 3, MySQL 8.4, brick/money, mPDF, league/oauth2-server, mcp/sdk 0.10,
Vite + Tailwind 4 + Naja + Alpine.js, Nette Tester, PHPStan 8, Playwright.

## Spuštění

```bash
cp docker/docker-compose.traefik.example.yml docker-compose.yml
cp config/local.example.neon config/local.neon
make up && make install && make migrate && make keys && make seed
```

Aplikace: `https://fakturace.<DEV_DOMAIN>` (doména v `.env`, viz [`docs/tech/provoz.md`](docs/tech/provoz.md)) – demo účet
`demo@example.invalid` / `demo-heslo-123`.

| Příkaz | |
| --- | --- |
| `make check` | lint, PHPStan 8 + vrstvy, coding standard, testy, TypeScript + ESLint |
| `make test` / `make e2e` | unit + integrační testy / Playwright |
| `make docs` | screenshoty nápovědy + kontrola odkazů |
| `make assets` / `make assets-dev` | build frontendu / Vite s HMR |
| `make console CMD="pdf:regenerate --missing"` | konzole |

## Nasazení

GitHub Actions (`.github/workflows/ci.yml`) testují každý push a PR; tag `vX.Y.Z` vydá produkční image
(PHP 8.6 + Apache, Imagick pro fotky HEIC/AVIF/WebP) do `ghcr.io/zarubaj/fakturace` (`X.Y.Z`, `X.Y`, `X`, `latest`).
Spuštění přes docker compose nebo Docker Swarm s externí MySQL: [`docs/tech/nasazeni.md`](docs/tech/nasazeni.md).

## Dokumentace

- Uživatelská nápověda: [`docs/user/`](docs/user/README.md)
- Technická dokumentace: [`docs/tech/`](docs/tech/README.md), rozhodnutí [`docs/adr/`](docs/adr/)

## Licence

[MIT](LICENSE) – vývojová verze bez záruky a bez odpovědnosti autorů za následky použití (viz upozornění nahoře).
