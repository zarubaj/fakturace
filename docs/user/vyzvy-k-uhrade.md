# Výzvy k úhradě

![Seznam výzev k úhradě](screenshots/vyzvy--seznam.png)

**Výzva k úhradě** je podklad k platbě – odběratel z ní vidí, kolik, kam a s jakým variabilním symbolem zaplatit
(včetně QR platby). **Není to účetní ani daňový doklad**: do přehledu, příjmů a výdajů, peněžního deníku ani do
Daňového přehledu se nepočítá. Hodí se pro předplatné, zálohy na služby nebo práci „až po zaplacení“.

Výzvy najdete v menu **Výzvy k úhradě**, mají vlastní seznam se stejnými filtry jako faktury.

## Nová výzva

![Editor výzvy s obdobím plnění](screenshots/vyzva-editor--obdobi.png)

Editor je stejný jako u faktury (odběratel, položky, splatnost, účet, poznámky). Navíc můžete vyplnit **období
plnění** – například platnost předplatného od–do; vytiskne se na PDF. Období jde zadat i na faktuře.

## Vystavení a číslo

Vystavením výzva dostane číslo z vlastní [číselné řady](ciselne-rady.md) **VU – Výzvy k úhradě** (výchozí formát
`{YY}31{NNNNNN}`, tedy `2631000001`, `2631000002`…). Variabilní symbol je číslo výzvy – nikdy se nepotká
s variabilním symbolem faktury (`{YY}11…`) ani přijatého dokladu.

![Vystavená výzva k úhradě](screenshots/vyzva-detail--vystavena.png)

PDF má titulek **Výzva k úhradě**, nemá datum zdanitelného plnění (DUZP) a v patičce nese text „Toto není daňový
doklad. Po připsání platby vystavíme fakturu“ (u plátce DPH „fakturu – daňový doklad“). Soubor se jmenuje
`vyzva-k-uhrade-<číslo>.pdf`.

Vystavenou výzvu můžete upravit, dokud ji neodešlete – stejně jako fakturu (číslo, řada a variabilní symbol
zůstávají). Koncept výzvy jde smazat.

## Úhrada výzvy a faktura

Platbu výzvy zaznamenáte stejně jako u faktury (**Přidat platbu**, **Označit jako zaplacené**), nebo se spáruje
z [bankovního výpisu](banka.md) podle variabilního symbolu výzvy a přesné částky.

Jakmile je výzva **uhrazená celá**, aplikace k ní **automaticky vystaví fakturu**:

- **položky, ceny, měnu, účet a variabilní symbol** převezme z výzvy (odběratel platil na VS výzvy, faktura má
  stejný VS), **odběratele** z aktuálních údajů v kontaktech (např. nová adresa),
- číslo dostane z výchozí řady **faktur**, **datum vystavení** je den zpracování platby (řada jde po sobě),
- u plátce DPH je **datum zdanitelného plnění** den úhrady (i když padne do předchozího měsíce), titulek PDF je
  *Faktura – daňový doklad*; u neplátce *Faktura* s DUZP = datum vystavení,
- **platby výzvy přejdou na fakturu** (se svým datem úhrady i vazbou na bankovní pohyb) – v příjmech, peněžním
  deníku a Daňovém přehledu je platba jen jednou, u faktury,
- PDF faktury uvádí „Na základě výzvy k úhradě č. …“ a „Uhrazeno – neplaťte“, bez QR platby.

Výzva pak má štítek **vyřízeno** a odkaz na fakturu; je neměnná (žádné další platby, úpravy ani zrušení).

**Částečná úhrada** fakturu nevystaví. Fakturu ale můžete kdykoli vystavit ručně tlačítkem **Vystavit fakturu**
(i před úhradou): bude na celou částku výzvy, dosavadní platby přejdou na ni a doplatek na stejný variabilní symbol
se spáruje už s fakturou.

**Automat nevystaví fakturu**, pokud je v Nastavení → Číselné řady vypnutý (*Po úplné úhradě výzvy automaticky
vystavit fakturu*), chybí aktivní řada faktur, nebo má odběratel v kontaktech **jiné IČO** než na výzvě (jiný
subjekt). Platba se i tak uloží a výzva ukáže upozornění „uhrazená, faktura nevystavena“; na přehledu uvidíte počet
takových výzev. Plátce DPH upozorní i na lhůtu 15 dnů pro daňový doklad.

**Storno faktury** vzniklé z výzvy vrátí platby zpět na výzvu – ta je zase uhrazená bez faktury a novou fakturu
vystavíte ručně.

## Odeslání e-mailem

Výzvu odešlete z detailu tlačítkem **Odeslat e-mailem** stejně jako fakturu ([E-maily](emaily.md)); dialog nabídne
šablony výzvy – **Výzva k úhradě**, po splatnosti **Připomínka výzvy**, u zrušené **Zrušení výzvy**. E-mail
upozorní, že po připsání platby přijde faktura (u plátce DPH faktura – daňový doklad), uvede období plnění a přiloží
PDF `vyzva-k-uhrade-<číslo>.pdf`. Odesláním se výzva zamkne jako faktura.

Fakturu vystavenou po úhradě může aplikace **hned odeslat** odběrateli šablonou **Faktura po úhradě výzvy**
(Nastavení → Číselné řady → *Automaticky vystavenou fakturu hned odeslat e-mailem*). Odesílá se nejvýše 20 e-mailů
na jednu akci (např. import výpisu) a 100 za hodinu; faktury, které se neodeslaly (limit, chyba SMTP, chybějící
e-mail odběratele), ukáže přehled a odešlete je tlačítkem **Odeslat e-mailem**.

## Zrušení výzvy

Výzva není účetní doklad, proto se **nestornuje opravným (záporným) dokladem** – stačí ji zrušit: **Další akce →
Zrušit výzvu**. Důvod je nepovinný. Výzva dostane štítek *zrušeno*, číslo zůstane obsazené a PDF ke stažení nese
razítko **ZRUŠENO**. Zrušenou výzvu už nejde upravit ani zaplatit. Zrušit jde jen výzvu bez plateb.

## Smazání výzvy

Smazat (s uvolněním čísla pro další výzvu) jde jen **poslední vystavenou výzvu řady**, která:

- ještě nebyla **odeslaná** – odeslanou výzvu má odběratel v e-mailu, proto ji jde jen zrušit,
- nemá platby,
- a na její variabilní symbol **nečeká v bance nespárovaná platba** (jinak by uvolněný symbol platbu později
  přisoudil jinému dokladu).

Starší výzvu jde jen zrušit.

## Co přijde dál

Výzvy (nebo faktury) vystavované pravidelně pro předplatné nastavíte v [Pravidelných dokladech](pravidelne-doklady.md).
