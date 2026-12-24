# Nastavení firmy

Nastavení patří vždy **aktivní firmě** (přepínač v hlavičce).

## Údaje firmy

![Nastavení firmy](screenshots/nastaveni-firma--udaje.png)

- **Načíst z ARES** (lupa u IČO) doplní název, právní formu, DIČ a adresu sídla; u firem zapsaných v obchodním
  rejstříku i text o zápisu (soud, oddíl, vložka).
- **Právní forma** určuje podobu [Daňového přehledu](danovy-prehled.md): u fyzické osoby (OSVČ) výpočet daně
  a pojistného, u právnické osoby (např. s.r.o.) jen fakturované výnosy a limity. Změnu lze kdykoli vrátit, uložené
  daňové profily zůstanou.
- **Text o zápisu v rejstříku** je celá věta, která se tiskne pod dodavatelem, např.
  „Fyzická osoba zapsaná v živnostenském rejstříku vedeném Úřadem městské části Praha 2“.
- **Splatnost** a **texty nad položkami / pod součtem** se předvyplní do každé nové faktury.

Změna údajů se projeví jen na nových fakturách; vystavené faktury mají údaje uložené z okamžiku vystavení.

## Logo

Pod údaji firmy je sekce **Logo**. Nahrajte obrázek **PNG nebo JPG** (nejvýš 1 MB; HEIC, AVIF a WebP se převedou na PNG, pokud to server umí) – na PDF faktur a výzev
k úhradě se vytiskne vlevo nahoře (poměr stran zůstává). Nejlépe vypadá logo na šířku
s průhledným nebo bílým pozadím. Bez loga zůstane místo v hlavičce prázdné.

- Nové logo se použije na **koncepty a nově vystavené** doklady. Už vystavené doklady si ponechají logo
  z okamžiku vystavení (stejně jako údaje firmy); u nezamčené faktury ho převezme **Obnovit údaje dodavatele**.
- **Velikost loga na faktuře** (u nahraného loga): malé (nejvýš 36 × 10 mm), střední (48 × 15 mm) nebo velké
  (60 × 20 mm, výchozí). Obrázek kvůli tomu nezmenšujte – ve vyšším rozlišení je tisk ostřejší. Velikost se stejně
  jako logo změní jen na konceptech a nově vystavených dokladech.
- **Odebrat logo** ho přestane používat na nových dokladech, vystavené doklady ho dál mají.

## DPH – registrace plátce a identifikované osoby

Pod údaji firmy je sekce **DPH**. Zapisuje se do ní, **od kterého dne** jste podle rozhodnutí finančního úřadu
plátcem DPH nebo identifikovanou osobou a případně **do kdy** (zrušení registrace). Bez registrace jste neplátce.

![Nová registrace k DPH](screenshots/nastaveni-firma--dph-nova.png)

- **Přidat registraci**: stav (plátce / identifikovaná osoba), DIČ, *Platí od*, nepovinně *Platí do*, u plátce
  zdaňovací období (měsíc / čtvrtletí) a poznámka (např. číslo jednací rozhodnutí). Registraci od budoucího dne
  můžete zadat předem – do té doby se nic nemění.
- Doklad se řídí stavem ke **dni uskutečnění zdanitelného plnění** (DUZP), ne k datu vystavení. Faktura za plnění
  ještě před registrací je i po registraci fakturou neplátce.
- **Ukončit** zapíše poslední den registrace. Když se zaregistrujete znovu, přidejte novou registraci – mezera mezi
  nimi je období neplátce. Nová trvající registrace sama ukončí předchozí trvající (např. identifikovaná osoba → plátce, změna
  zdaňovacího období k 1. lednu).
- Registraci, která by změnila režim **už vystavených faktur**, aplikace neuloží a vypíše, kterých dokladů se týká –
  nejdřív je opravte, nebo zvolte jiné datum. **Smazat** jde jen chybně zadanou registraci bez vystavených faktur.
- DIČ platné registrace se ověří v **Registru plátců DPH** Finanční správy. Registr nevede datum registrace – to
  zadáváte vy; nový plátce se v registru objeví se zpožděním, proto je nenalezené DIČ jen upozornění.
- Při **migraci** faktur z jiného systému zadejte registraci k DPH ještě **před importem**, pokud se stav během
  importovaného období měnil.

Jak se pak vystavují faktury s DPH, opravné doklady a přehled DPH, popisuje [DPH](dph.md).

## E-maily

Záložka **E-maily** nastavuje odesílání faktur z vašeho e-mailu (SMTP) a šablony e-mailů – viz
[Odesílání faktur e-mailem](emaily.md).

## Bankovní účty

![Bankovní účty](screenshots/nastaveni-ucty--seznam.png)

Bez bankovního účtu nejde vystavit fakturu s platbou převodem. IBAN se dopočítá z čísla účtu a kódu banky –
je potřeba pro **QR platbu** na faktuře.

![Nový bankovní účet](screenshots/nastaveni-ucty--novy.png)

**Typ** účtu: bankovní účet, nebo **pokladna** (hotovost, bez čísla účtu; hotovostní pohyby se zatím neevidují,
pokladen můžete mít víc – např. korunovou a eurovou).

**Měna** účtu: pro faktury v cizí měně si založte účet v dané měně (např. eurový účet) – na faktuře se pak
zobrazí jeho IBAN a BIC a QR platba v měně faktury.

Volba **Automaticky párovat platby z výpisů** zapne u účtu automatické přiřazování příchozích plateb k fakturám
při importu výpisu (štítek **párování** v seznamu účtů) – viz [Banka](banka.md).

## Jednotky a způsoby úhrady

![Jednotky](screenshots/nastaveni-jednotky--seznam.png)

Jednotka se na položku faktury kopíruje jako text – úprava nebo smazání jednotky vystavené faktury nezmění.

![Způsoby úhrady](screenshots/nastaveni-zpusoby-uhrady--seznam.png)

Způsob úhrady určuje **zaokrouhlení** (převodem bez zaokrouhlení, hotově na celé koruny), zobrazení
bankovního spojení a QR platby v PDF.

## Kategorie příjmů a výdajů

Záložka **Kategorie** – členění příjmů a výdajů pro statistiky a daňovou evidenci, viz
[Kategorie příjmů a výdajů](kategorie-a-pravidla.md).
