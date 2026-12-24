# 0005 – ARES, dvoufázové ověření (TOTP) a passkey

**Stav:** přijato

Předvyplnění firem z ARES a další přihlašovací faktory:

- **ARES** – vlastní adaptér nad REST API MF (`symfony/http-client`, už v projektu) místo `h4kuna/ares`.
  Rozhraní `BusinessRegistry` v aplikační vrstvě, v testech fixtury. Jen předvyplnění
  formulářů, žádná automatická synchronizace údajů.
- **TOTP** – `spomky-labs/otphp` (RFC 6238); klíč šifrovaný klíčem aplikace, záložní kódy jako HMAC, ochrana proti
  opakovanému použití kódu.
- **Passkey** – `web-auth/webauthn-lib` jako další přihlašovací metoda
  vedle hesla, bez atestace; passkey nahrazuje heslo i TOTP.

TOTP a passkey jsou jen ve webovém UI; API a MCP dál používají OAuth 2.1 (správa přihlašovacích faktorů přes token
by druhý faktor obcházela). Podrobnosti: [ares.md](../tech/ares.md), [zabezpeceni-prihlaseni.md](../tech/zabezpeceni-prihlaseni.md).
