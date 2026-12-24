# Zabezpečení přihlášení: TOTP a passkey

Doplňuje přihlášení heslem (`AuthenticateHandler`, argon2id, rate limit `DbLoginThrottle`). Rozhodnutí v
[ADR 0005](../adr/0005-ares-totp-passkey.md). Obojí je jen ve webovém UI – API a MCP používají OAuth tokeny
(správa vlastních přihlašovacích faktorů přes token by obcházela smysl druhého faktoru).

## Tok přihlášení

```
heslo ──► AuthenticateHandler ──► TOTP vypnuté ─────────────► LoginService::complete ─► session
                                  TOTP zapnuté ─► Sign:twoFactor ─► CompleteTotpLoginHandler ─┘
passkey ─► PasskeyLoginOptionsQuery (výzva) ─► prohlížeč ─► PasskeyLoginHandler ─────────────┘
```

- `AuthenticatedUser::$totpRequired` – heslo platí, přihlášení ještě neproběhlo (session `twoFactor` drží jen
  `userId` a „zůstat přihlášen“, 10 minut; id session se po hesle regeneruje).
- `LoginService::complete()` – společné dokončení: členství v účtu, `last_login_at`, vynulování rate limitu.
- Druhý krok sdílí rate limit s heslem (10 chybných pokusů / 15 min na e-mail i IP). `LoginThrottle::attempt()`
  pokus zapíše **před** ověřením a spočítá řádky s ID ≤ svému (souběžné požadavky limit nepřekročí); po úspěchu se
  pokus smaže (`forget`), úspěšná přihlášení se tedy nepočítají. Neznámý e-mail ověřuje heslo proti fiktivnímu
  Argon2id hashi (`AuthenticateHandler::TimingHash`) – doba odpovědi neprozradí, zda účet existuje.
- Potvrzení citlivé akce heslem v přihlášené části (`PasswordConfirmation`: změna hesla, zapnutí/vypnutí TOTP,
  nové záložní kódy, přidání i odebrání passkey) má stejný limit na e-mail a volá se mimo transakci (chybný pokus zůstane).
- Session: `sessionVersion` se kontroluje v `BasePresenter::startup()` pro každou stránku (i přihlášení a souhlas
  OAuth), ne jen v zabezpečené části. Bez „zůstat přihlášen“ vyprší po 8 h nečinnosti, jinak 30 dní.
- Změna hesla a „Odhlásit všude“ zvýší `sessionVersion` a zneplatní i OAuth tokeny a kódy uživatele
  (`UserTokenRevocation`, implementuje `OAuthStorage::revokeAll`); tokeny aplikací účtu (client credentials) ne.
- Odhlášení (`/odhlaseni`) projde jen z vlastní stránky nebo zadanou adresou (`Sec-Fetch-Site` `same-origin`/`none`);
  odkaz z cizího webu (logout CSRF) přesměruje na přehled.
- Spotřebování kroku TOTP i záložního kódu zamkne řádek (`AccountRepository::lockForUpdate`, `SELECT … FOR UPDATE`
  s načtením aktuálního stavu) – dva souběžné požadavky se stejným kódem neprojdou oba, druhý dostane
  `auth.totp_invalid`.
- Passkey s `userVerification: required` je sám dvoufázový (vlastnictví + PIN/biometrie), TOTP se po něm nežádá.

## Registrace

- Veřejnou registraci lze vypnout (`registration.enabled`, Docker `REGISTRATION_ENABLED`, `Presentation\Sign\RegistrationSettings`).
- Rate limit: nejvýše 5 založených účtů z jedné IP za hodinu (`registrationThrottle`, tabulka `registration_attempt`,
  `Application\Account\RegistrationThrottle`); `RegisterAccountHandler` ho uplatní jen s předanou IP (web), seed
  a testy IP nepředávají. E2E má limit prakticky vypnutý (`config/e2e.neon`).
- Mezi 1. a 2. krokem je heslo v session jen zašifrované klíčem aplikace (`SecretSealer`), ne v plaintextu.
- Formuláře a signál ARES registrace fungují jen v akci `Sign:up` se zapnutou registrací (jinak 404) – vypnutou
  registraci nejde obejít odesláním formuláře na `/prihlaseni`.
- Obsazený e-mail se počítá do limitu registrace (jinak by šlo neomezeně zjišťovat registrované adresy).

## TOTP (`Application\Account\Totp`, `Infrastructure\Security\OtphpTotp`)

- RFC 6238 přes `spomky-labs/otphp`: SHA-1, 6 číslic, 30 s, klíč 160 bitů; čas z `Clock` (PSR-20 adaptér).
- Tolerance ±1 krok; `user.totp_last_step` brání opakovanému použití kódu (i kódu z kroku zapnutí).
- Klíč v `user.totp_secret` je zašifrovaný (`v1:` + base64(nonce ‖ sodium secretbox)); klíč pro šifrování se odvozuje
  BLAKE2b z `config/keys/oauth-encryption.key` (účel `totp-secret`). **Výměna šifrovacího klíče zneplatní všechna
  TOTP** – uživatelé se pak přihlásí záložním kódem nebo jim správce TOTP vypne (viz níže).
- Zapnutí: `StartTotpSetupHandler` vytvoří zapečetěný klíč (drží se v session `totpSetup`, do DB se nic nezapíše),
  `EnableTotpHandler` ho uloží až po ověření kódu a vrátí 10 záložních kódů.
- Záložní kódy (`user_recovery_code`): 10 znaků z abecedy bez zaměnitelných znaků (~50 bitů), v DB jen
  HMAC-SHA256 s odvozeným klíčem (`recovery-code`), porovnání bez ohledu na velikost písmen a pomlčky, `used_at`.
- Vypnutí a nové záložní kódy vyžadují heslo (`DisableTotpHandler`, `RegenerateRecoveryCodesHandler`).

Ztracený telefon i záložní kódy – vypnutí správcem: `make console CMD="user:totp-reset --email=…"`
(`ResetTotpHandler`; passkey zůstávají).

## Passkey (`Application\Account\PasskeyCeremony`, `Infrastructure\Security\WebauthnPasskeyCeremony`)

- `web-auth/webauthn-lib` 5: discoverable credential (`residentKey: required`), `userVerification: required`,
  atestace `none`, algoritmy ES256 a RS256, timeout 2 min.
- **RP ID = host požadavku**, origin = schéma + host + port požadavku (`BasePresenter::passkeyRelyingParty`);
  passkey proto platí jen na doméně, kde vznikl. HTTP bez TLS je povolené jen pro hosty z parametru
  `passkey.insecureHosts` (výchozí `localhost`, v E2E i `app-e2e`).
- Ceremonie má dva požadavky: signál `passkeyOptions!` vrátí volby (JSON), stav (serializované volby s výzvou)
  zůstane v session `passkey` (5 minut, jednorázově); odpověď prohlížeče přijde skrytým polem formuláře
  (`assets/js/passkey.ts`) – formuláře mají CSRF ochranu, signály Nette kontrolu same-origin.
- Přidání passkey vyžaduje současné heslo (`AddPasskeyHandler`, `password.invalid`) – uchycená session by jinak
  stačila k trvalému přístupu bez hesla (passkey přežije i změnu hesla). Formulář nepustí ceremonii bez vyplněného
  názvu a hesla.
- `user.passkey_handle` – náhodný WebAuthn `user.id` (32 B, base64url), bez osobních údajů; vzniká s prvním passkey.
- `user_passkey`: `credential_id` (base64url, unikátní), `record` (JSON `CredentialRecord` knihovny – veřejný klíč,
  čítač podpisů, příznaky zálohy), název, `last_used_at`. Přihlášení ověří podpis výzvy, origin, RP ID, user handle
  a čítač a záznam aktualizuje.

## Testy

- `tests/Integration/SecurityTest.phpt` – TOTP (zapnutí, druhý krok, opakované použití, tolerance, záložní kódy,
  rate limit, vypnutí, šifrování v DB), aplikační logika passkey s nahrazenou ceremonií (včetně potvrzení heslem)
  a rate limit registrace.
- `tests/e2e/specs/security.spec.ts` – celý tok v Chromiu: TOTP s kódy počítanými v testu (server má pevný čas)
  a passkey s **virtuálním authenticatorem** (CDP `WebAuthn.addVirtualAuthenticator`) – skutečná WebAuthn
  kryptografie. Spec běží v plném Chromiu (`channel: 'chromium'`) s `--unsafely-treat-insecure-origin-as-secure`,
  protože E2E jede po HTTP a `chromium-headless-shell` příznak ignoruje.
