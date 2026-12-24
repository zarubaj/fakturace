# Kontakty (odběratelé)

![Kontakty](screenshots/kontakty--seznam.png)

Kontakty jsou **společné pro všechny firmy vašeho účtu**. Kontakt můžete upravit nebo deaktivovat – neaktivní se
nenabízí v nových fakturách. Vystavené faktury mají údaje odběratele uložené, změna kontaktu je nezmění.

![Nový kontakt](screenshots/kontakty--novy.png)

**Splatnost (dny)** u kontaktu přepíše výchozí splatnost firmy pro jeho faktury. **Fakturační e-maily** jsou
příjemci faktur [odesílaných e-mailem](emaily.md) – více adres oddělte čárkou nebo novým řádkem; prázdné pole znamená,
že se použije e-mail kontaktu.

## Údaje z ARES

Vyplňte **IČO** a klikněte na lupu vedle něj (nebo stiskněte Enter) – název, DIČ a adresa sídla se doplní
z registru ARES. Údaje před uložením zkontrolujte; prázdné údaje z registru vámi vyplněná pole nepřepíšou.
Stejně funguje IČO u odběratele přímo v editoru faktury, u nové firmy a v nastavení firmy.

![Kontakt z ARES](screenshots/kontakty--ares.png)

Když IČO nemá platnou kontrolní číslici nebo subjekt v ARES není, zobrazí se to pod polem. Když ARES zrovna
neodpovídá, vyplňte údaje ručně.

## Bankovní účty

Pole **Bankovní účty** – jeden účet na řádek ve tvaru `670100-2212345678/6210`, nebo IBAN (zahraniční účet).
První účet je **výchozí**: použije se pro QR platbu a příkaz k úhradě přijatého dokladu. Podle účtů kontaktu
aplikace v [Bance](banka.md) pozná, od koho nebo komu platba je, a nabídne doklady tohoto kontaktu. Když spárujete
platbu z účtu, který kontakt ještě nemá, účet se ke kontaktu uloží sám.

