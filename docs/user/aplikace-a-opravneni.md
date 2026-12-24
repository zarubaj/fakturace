# Aplikace a přidělená oprávnění

Aplikace (vlastní skripty, účetní software, AI asistenti přes MCP) přistupují k fakturaci přes OAuth 2.1 –
nikdy nedostanou vaše heslo. Technické detaily: [REST API](../tech/api.md), [MCP server](../tech/mcp.md).

## Aplikace

![Aplikace](screenshots/aplikace--prehled.png)

- **Registrované aplikace** – založíte název, redirect URI a povolená oprávnění. Důvěrný klient (pro vlastní
  skripty) dostane secret, který se zobrazí jen jednou.

![Nová aplikace](screenshots/aplikace--nova.png)

- **Povolené zdroje MCP klientů** – MCP klienti (např. Claude) se identifikují adresou svých metadat. Přihlásit
  se smí jen klient z povoleného zdroje, např. `claude.ai` nebo `*.anthropic.com`. Výchozí seznam je prázdný.
- **MCP klienti (CIMD)** – klienti, kteří se už přihlásili; metadata lze obnovit.

## Souhlas s přístupem

Když se aplikace poprvé přihlásí, uvidíte její název, zdroj a požadovaná oprávnění a vyberete účet, ke kterému
dostane přístup.

## Přidělená oprávnění

![Přidělená oprávnění](screenshots/opravneni--seznam.png)

Seznam aplikací, kterým jste dali přístup, s datem udělení a posledního použití. **Odvolat** okamžitě
zneplatní přístup aplikace – musela by se přihlásit znovu.
