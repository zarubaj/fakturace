# 0003 – OAuth 2.1 s CIMD místo dynamické registrace

**Stav:** přijato

league/oauth2-server (auth code + PKCE povinné pro všechny klienty, refresh s rotací, client credentials).
Token je vázaný na uživatele a účet (`sub` = `<userId>:<accountId>`), firma se volí v každém požadavku.
MCP klienti se identifikují Client ID Metadata Documentem; povolení řídí allowlist zdrojů per účet
(výchozí prázdný). Udělené souhlasy jsou v `oauth_consent` a jejich odvolání zneplatní tokeny.
Klíče (RS256 + šifrovací) jsou v `config/keys` mimo git (`make keys`).
