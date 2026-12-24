# Faktury

![Seznam faktur](screenshots/faktury--seznam.png)

- Seznam filtrujete podle **stavu** (koncept, nezaplaceno, částečně, zaplaceno, po splatnosti, stornováno), **roku**
  a textu (číslo, variabilní symbol, odběratel). Hledání aktivuje klávesa **/**.
- **Koncept** je faktura bez čísla – jde upravit i smazat.
- **Po splatnosti** není samostatný stav, ale štítek u nezaplacené faktury po datu splatnosti.

## Přehled

![Přehled](screenshots/prehled--faktury.png)

Součty za aktuální rok: vystaveno, nezaplaceno a po splatnosti; pod nimi posledních 10 faktur.

## Úprava vystavené faktury a zámek

Vystavenou fakturu můžete **upravit, dokud ji neodešlete** – číslo, řada a variabilní symbol zůstávají, PDF se po
uložení vytvoří znovu. Odesláním e-mailem, ručním označením „odesláno“ nebo převzetím migrací se faktura **zamkne**
(štítek Odesláno a ikona zámku); zamčenou fakturu lze po potvrzení odemknout. Podrobně v
[Odesílání faktur e-mailem](emaily.md).

## Smazání vystavené faktury

Vystavenou fakturu, kterou jste ještě **neodeslali** a nemá platby, můžete smazat (**Další akce → Smazat fakturu**),
pokud je **poslední fakturou své číselné řady** v daném roce. Její číslo se uvolní a dostane ho další vystavená
faktura, takže v řadě nevznikne mezera. Záznam o smazání zůstává v historii; samotná faktura se v seznamech,
přehledu ani daňovém přehledu už nezobrazuje. Starší fakturu (není poslední) nebo odeslanou fakturu smazat nejde –
použijte storno.

## Storno

![Storno](screenshots/faktura-detail--storno.png)

Stornovat lze vystavenou fakturu **bez plateb** (případné platby nejdřív smažte). Je nutné uvést důvod.
Číslo zůstane obsazené a PDF se nemění – storno je stav v aplikaci. Omylem stornovanou fakturu nahradíte novou.

## Faktura v cizí měně

V editoru zvolte **Měnu** (EUR, USD…). Ceny položek zadáváte v této měně. **Kurz** se doplní sám podle kurzu ČNB
k datu vystavení, nebo ho zadáte ručně; v detailu faktury pak vidíte **odhad v Kč**. Vyberte **bankovní účet ve stejné
měně** (Nastavení → Bankovní účty, pole Měna) – na faktuře bude jeho IBAN a BIC a QR platba v měně faktury.

Rozhodující pro daňovou evidenci je částka, která vám skutečně přišla na účet – viz [Platby](platby.md#faktura-v-cizí-měně).

## Kategorie

Faktura má **kategorii příjmu** (pole **Kategorie** v editoru, předvyplní se výchozí kategorie z Nastavení →
Kategorie, typicky *Prodej služeb*). Položka může mít vlastní kategorii – odkaz **Více** pod názvem položky; jinak platí
kategorie faktury. Kategorie se na fakturu netiskne, slouží pro statistiky příjmů a výdajů
([Kategorie příjmů a výdajů](kategorie-a-pravidla.md)).

Kategorii faktury jde změnit i u odeslané (zamčené) nebo stornované faktury v detailu v bloku interních údajů;
PDF ani otisk obsahu se tím nemění.

## Interní poznámka, štítky, historie

V detailu faktury jde kdykoli upravit interní poznámku a štítky (netisknou se). Historie ukazuje, kdo a kdy
fakturu vytvořil, vystavil, upravil, odeslal, odemkl, zaplatil… (i přes API nebo MCP). Zelený štítek **Obsah odpovídá
otisku** potvrzuje, že se obsah faktury od posledního uložení nezměnil mimo aplikaci.
