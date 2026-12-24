# Migrace dat – převzetí faktur z jiného systému

Přecházíte z jiného fakturačního programu? Vydané faktury z něj převezmete jednorázově ze souborů
**ISDOC** (český standard elektronické faktury, exportuje ho většina fakturačních a účetních programů).
Převzaté faktury se uloží jako **vystavené s původním číslem** – navazující číslování, [daňový přehled](danovy-prehled.md)
i [párování plateb z banky](banka.md) s nimi počítají.

Stejně převezmete i **přijaté faktury** od dodavatelů (volba **Doklady → přijaté faktury**, nebo tlačítko
**Import ISDOC** v [Přijatých dokladech](prijate-doklady.md#import-z-isdoc)) – odběratelem v souboru musí být vaše firma.

Migrace není v hlavním menu (použijete ji jednou): otevřete ji odkazem **Migrace dat z jiného systému** v
**Nastavení**, odkazem u prázdného seznamu faktur, nebo přímo na adrese `/migrace`.

## Postup

1. V původním systému vyexportujte vydané faktury ve formátu **ISDOC** – soubory `.isdoc`, balíčky `.isdocx`
   nebo jeden **ZIP** s mnoha soubory (jiné soubory v ZIP, např. PDF, se přeskočí).
2. Vyberte soubory (i víc najednou) a klikněte na **Zkontrolovat**. Nic se neuloží – uvidíte náhled:
   co se převezme, co už v aplikaci je a co nejde převzít a proč.
3. Když náhled sedí, klikněte na **Importovat** (soubory zůstaly vybrané).

![Náhled převzetí](screenshots/migrace--nahled.png)

Převzaté faktury jsou označené jako **odeslané a zamčené** (odběratel je dostal z původního systému); upravit je jde
jen po [odemknutí](emaily.md).

Import můžete bezpečně opakovat: faktura s číslem, které už ve firmě je, se přeskočí (**už existuje**).
Velké exporty proto klidně nahrajte po částech.

![Výsledek importu](screenshots/migrace--vysledek.png)

## Co se převezme

- **Číslo, variabilní a konstantní symbol, data** (vystavení, DUZP, splatnost), položky, poznámka a celková částka
  včetně zaokrouhlení. Aplikace součty přepočítá a musí jí vyjít stejná částka jako v souboru.
- **Dodavatel a odběratel tak, jak jsou na faktuře** – i když se mezitím změnil váš název nebo adresa odběratele.
- **Odběratel v kontaktech**: najde se podle IČO (bez IČO podle přesného názvu). Chybějící odběratele aplikace
  založí jako nové kontakty – volbu můžete vypnout.
- **Způsob úhrady a bankovní účet**: podle druhu platby a čísla účtu v souboru, pokud je máte v [nastavení](nastaveni-firmy.md).
- **Navázání číselné řady**: odpovídá-li číslo formátu vaší řady (např. `2511000042` řadě `{YY}11{NNNNNN}`),
  další faktura v daném období na něj naváže (`2511000043`) – nemusíte nic nastavovat ručně
  (viz [Číselné řady](ciselne-rady.md)). Čísla v jiném formátu (např. `FV-2024-0107`) se převezmou bez řady.
- **Původní soubor** si stáhnete v detailu faktury tlačítkem **Původní ISDOC**. PDF faktury se vytváří z převzatých
  údajů šablonou aplikace.

![Převzatá faktura](screenshots/migrace--faktura.png)

Převzatá faktura má štítek **převzato** a v historii záznam o migraci. Je odeslaná a zamčená jako každá odeslaná
faktura – nejde smazat, upravit jen po [odemknutí](emaily.md), stornovat kdykoli.

## Úhrady

Stav úhrady se ze souborů **nepřenáší** (ISDOC ho neobsahuje) – převzaté faktury jsou nezaplacené a starší budou
**po splatnosti**. Zaplacené faktury doplňte v detailu platbou (**Přidat platbu** s datem skutečné úhrady),
nebo importujte bankovní výpisy z období a nechte platby [spárovat](banka.md). Na datu úhrady záleží
v daňovém přehledu (příjmy se počítají podle zaplacení).

## Co zatím převzít nejde

Takové doklady náhled označí jako **chyba** s vysvětlením a ostatní se převezmou:

- faktury, kde dodavatelem není vaše firma (porovnává se IČO) – přijaté faktury zatím aplikace neeviduje,
- dobropisy, vrubopisy, zálohové faktury a daňové doklady k záloze,
- faktury s DPH, faktury v cizí měně a faktury s odečtenými zálohami,
- faktury, jejichž součty nesedí (cena × množství ≠ částka položky, součet položek ≠ celková částka) nebo
  s jednotkovou cenou na víc než 2 desetinná místa.

Jeden soubor smí mít nejvýše 10 MB a jedno nahrání celkem 16 MB.
