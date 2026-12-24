# Technická dokumentace

- [Architektura](architektura.md) – vrstvy, tok požadavku, pravidla závislostí
- [Datový model](datovy-model.md) – tabulky (generováno z Doctrine metadat), peníze, snapshoty
- [Číselné řady](ciselne-rady.md) – formát, období, alokace čísla, navázání
- [REST API](api.md) – OAuth, endpointy, chyby, idempotence, příklady
- [MCP server](mcp.md) – tools, resources, připojení klientů (CIMD)
- [E-maily a zámek dokladu](emaily.md) – SMTP per firma, šablony a zástupné symboly, odeslání, zámek místo neměnnosti od vystavení
- [Import dokladů (migrace)](import-dokladu.md) – převzetí vydaných faktur z ISDOC, registr formátů, navázání řady
- [Bankovní výpisy a párování](bankovni-vypisy.md) – import (registr formátů, ABO/GPC), deduplikace, párování plateb
- [Výzvy k úhradě](vyzvy-k-uhrade.md) – document typu proforma, řada VU, oddělení od faktur a reportů, období plnění
- [Pravidelné doklady](pravidelne-doklady.md) – šablony, výpočet období, plánovač recurring:run, idempotence
- [Přijaté doklady](prijate-doklady.md) – document se směrem received, DPH po položkách, řada PF, služby
- [Příjmy a výdaje, peněžní deník](prijmy-a-vydaje.md) – výpočet z úhrad a zařazených plateb, statistika, CSV/PDF
- [Cizí měny](meny.md) – kurzy ČNB, měna dokladu a účtu, úhrady s částkou v Kč
- [Kategorie, ostatní platby a pravidla plateb](kategorie-pravidla.md) – skupiny a kategorie, daňový režim, zařazení pohybů, pravidla
- [Zabezpečení přihlášení](zabezpeceni-prihlaseni.md) – dvoufázové ověření (TOTP, záložní kódy), passkey (WebAuthn)
- [ARES](ares.md) – údaje subjektu podle IČO (předvyplnění firmy a odběratele)
- [DPH](dph.md) – registrace k DPH jako intervaly, stav k DUZP, kolize s doklady, Registr plátců DPH
- [Legislativa a Daňový přehled](legislativa.md) – parametry v čase, jak přidat nový rok, výpočet, strategie
- [Provoz](provoz.md) – vývojové prostředí, migrace, klíče, regenerace PDF
- [Nasazení](nasazeni.md) – GitHub Actions, image v ghcr.io, docker compose, Docker Swarm, externí MySQL, zálohy
- [Testování](testovani.md) – unit, integrační, E2E, statická analýza
- [Architektonická rozhodnutí](../adr/) – ADR

Uživatelská nápověda je oddělená v [`docs/user/`](../user/README.md).
