# Zabezpečení přihlášení

V **Můj účet → Zabezpečení** si zapnete dvoufázové ověření a přidáte passkey. Nastavení patří vám jako uživateli –
platí ve všech účtech a firmách, kam máte přístup.

![Zabezpečení](screenshots/zabezpeceni--prehled.png)

## Dvoufázové ověření (TOTP)

Po zapnutí se při přihlášení heslem zeptáme i na 6místný kód z ověřovací aplikace v telefonu (Google Authenticator,
Microsoft Authenticator, 1Password, Bitwarden a další).

![Zapnutí dvoufázového ověření](screenshots/zabezpeceni--zapnuti-totp.png)

1. Klikněte na **Zapnout dvoufázové ověření**.
2. V ověřovací aplikaci naskenujte QR kód (nebo opište klíč pod ním).
3. Zadejte kód, který aplikace ukazuje, a své současné heslo a potvrďte **Ověřit a zapnout**.
4. Zobrazí se **10 záložních kódů** – uložte si je (správce hesel, vytisknout). Uvidíte je jen jednou.

Při přihlášení pak po e-mailu a heslu zadáte kód z aplikace. Každý kód platí 30 sekund a jde použít jen jednou;
když máte v telefonu trochu rozjeté hodiny, projde i kód o krok starší nebo novější.

**Záložní kódy** použijete místo kódu z aplikace, když telefon nemáte po ruce. Každý jde použít jen jednou;
kolik vám jich zbývá, uvidíte v Zabezpečení. **Vygenerovat nové záložní kódy** (s potvrzením heslem) zneplatní
všechny dosavadní.

**Vypnout dvoufázové ověření** jde jen s potvrzením heslem. Záložní kódy tím přestanou platit.

Po 10 chybných kódech během 15 minut se přihlášení na chvíli zablokuje (stejně jako u hesla).

## Passkey

Passkey je přihlášení bez hesla – ověříte se otiskem prstu, obličejem, PINem zařízení nebo bezpečnostním klíčem
(YubiKey…). Passkey se ukládá v zařízení nebo ve správci hesel (iCloud Klíčenka, Google, 1Password…) a funguje jen
na tomto webu, takže ho podvodná stránka nevyláká.

- **Přidání:** v Zabezpečení vyplňte název (např. „MacBook“ nebo „Telefon“), potvrďte svým současným heslem
  a klikněte na **Přidat passkey**.
  Prohlížeč vás vyzve k ověření. Passkey si můžete přidat na víc zařízení.
- **Přihlášení:** na přihlašovací stránce klikněte na **Použít passkey** a vyberte ho. E-mail ani heslo nezadáváte
  a kód z aplikace se nevyžaduje – passkey s ověřením otiskem nebo PINem je sám o sobě dvoufázový.
- **Odebrání:** u passkey klikněte na **Odebrat** a potvrďte současným heslem. Přihlásit se s ním pak nepůjde, i když v zařízení zůstane
  (z prohlížeče nebo správce hesel ho smažete zvlášť).

Heslo zůstává jako záložní způsob přihlášení.
