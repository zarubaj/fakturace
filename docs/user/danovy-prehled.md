# Daňový přehled

**Finance → Daňový přehled** ukáže za zvolený rok příjmy, výdaje paušálem, daň z příjmů, sociální a zdravotní
pojištění, čistý příjem a kolik chybí do zákonných limitů. Počítá s výdajovým paušálem 60 % (živnost volná, IT).

Podoba přehledu závisí na **právní formě** firmy ([Nastavení firmy](nastaveni-firmy.md)). Vše níže platí pro
**fyzickou osobu (OSVČ)**; pro právnickou osobu viz [Právnická osoba](#právnická-osoba).

> Jde o **orientační výpočet**. Nenahrazuje daňové přiznání ani přehledy pro ČSSZ a zdravotní pojišťovnu.

## Příjmy a limity

![Daňový přehled bez profilu](screenshots/danovy-prehled--bez-profilu.png)

- **Příjmy** = platby přijaté k vystaveným fakturám v daném roce (daňová evidence počítá podle zaplacení).
  Platba v lednu za fakturu z prosince patří do nového roku. Stornované faktury se nepočítají. U plátce DPH je
  příjmem jen základ bez DPH (DPH není příjem, odvádí se finančnímu úřadu).
- **Obrat pro DPH** = vystavené faktury bez DPH podle data plnění (u neplátce data vystavení) – pro registraci k DPH
  je rozhodný obrat, ne platby.
- Graf ukazuje příjmy po měsících; barva sloupce odpovídá činnosti v měsíci (hlavní, vedlejší, žádná).
- Ukazatele limitů: zeleně do 80 %, oranžově od 80 %, červeně po překročení. Sledují se limity obratu DPH
  (2 000 000 Kč a 2 536 500 Kč; plátce místo nich limit 15 000 000 Kč pro čtvrtletní zdaňovací období), strop paušálu, hranice 23% daně, maximální vyměřovací základ sociálního
  pojištění, u vedlejší činnosti rozhodná částka a u dětí podmínka příjmu pro daňový bonus.

Přepínač roku nahoře nabízí aktuální rok a roky zpět do první vystavené faktury.

## Daňový profil roku

Daň a pojistné se spočítají až po uložení profilu. Všechny částky zadávejte **za celý rok**.

![Daňový profil](screenshots/danovy-prehled--profil.png)

- **Sleva na poplatníka** – vypněte, pokud ji uplatňujete u zaměstnavatele.
- **Počet dětí** – daňové zvýhodnění podle pořadí (1., 2., 3. a další dítě). Co se nevejde do daně, je daňový
  bonus – jen pokud příjmy ze zaměstnání a podnikání dosáhnou šestinásobku minimální mzdy.
- **Úroky z úvěru na bydlení, penzijní spoření (DPS), DIP a životní pojištění** – u polí je nápověda s limitem
  pro daný rok (u DPS se odečte jen část nad 20 400 Kč, s DIP a životním pojištěním dohromady nejvýše 48 000 Kč).
- **Ostatní příjmy** – zaměstnání (§ 6: hrubá mzda a sražené zálohy na daň) a ostatní příjmy (§ 10: příjem
  a výdaje). Sociální a zdravotní pojištění OSVČ se z nich nepočítá.
- **Činnost po měsících** – kliknutím na měsíc přepnete hlavní → vedlejší → žádná; rychlé volby „Celý rok
  hlavní / vedlejší“. U vedlejší činnosti vyberte důvod (zaměstnání, důchod, rodičovská…).

## Výsledek

![Výsledek a rozpis](screenshots/danovy-prehled--vysledek.png)

Karty ukazují čistý příjem (za rok, měsíčně a jako podíl z příjmů), daň, sociální a zdravotní pojištění.
Záporná daň znamená daňový bonus nebo přeplatek. Pod nimi je **rozpis krok za krokem** – každý řádek ukazuje
výpočet a použité legislativní parametry (po najetí myší odkaz na zákon).

- **Sociální pojištění** se platí z 55 % zisku, nejméně z minima za měsíce činnosti. Při vedlejší činnosti po
  celý rok a zisku pod rozhodnou částkou účast nevzniká a pojistné je 0 Kč.
- **Zdravotní pojištění** se platí z 50 % zisku, minimum jen za měsíce hlavní činnosti.

## Probíhající rok

Aktuální rok se počítá **ke dni** (výchozí dnes, v hlavičce lze zvolit konec uplynulého měsíce). Roční slevy,
odpočty a minima pojistného se rozpočítají na měsíce, které už probíhají – např. k 8. 11. je to 11/12, sleva
na poplatníka 30 840 × 11/12 = 28 270 Kč. Výsledek to vždy uvádí v poznámce. Ostatní příjmy zadané ročně se
také poměrují; zaškrtnete-li „skutečná částka k datu“, vezme se částka beze změny.

**Odhad za celý rok** přepočítá dosavadní příjmy lineárně na 12 měsíců a použije plné roční hodnoty. Je vždy
označený jako odhad a neukládá se.

## Uzavřené roky

Po skončení roku se výsledek při prvním zobrazení uloží. Další zobrazení ukazují uložený výsledek, i kdyby se
později změnily legislativní parametry nebo přibyla platba – přehled pak upozorní na rozdíl a nabídne
**Přepočítat podle aktuálních parametrů**. Opravou profilu uzavřeného roku vznikne nový uložený výsledek;
předchozí zůstávají v historii.

## Parametry roku

Tlačítko **Parametry roku** ukáže použité zákonné hodnoty (průměrná mzda, sazby, slevy, minima, limity) s platností
a zdrojem. Pro rok bez parametrů přehled zobrazí jen příjmy a hlášku „Chybí legislativní parametry pro rok …“.

![Parametry roku](screenshots/danovy-prehled--parametry.png)

Totéž je dostupné přes [API a MCP](aplikace-a-opravneni.md) (oprávnění *číst daňový přehled* a *měnit daňový profil*).

## Skutečné výdaje

Pod obratem je pro srovnání částka **Skutečné daňové výdaje** – součet daňových výdajů za rok z úhrad přijatých
dokladů a zařazených plateb ([Příjmy a výdaje](prijmy-a-vydaje.md)). Výpočet daně a pojistného dál používá paušální
výdaje; srovnání vám ukáže, jestli by se uplatnění skutečných výdajů vyplatilo.

## Právnická osoba

U firmy s právní formou **právnická osoba** (např. s.r.o.) přehled nic nepočítá – daň z příjmů, náklady, mzdy
a zálohy zpracovává účetní, které faktury předáváte. Ukazuje jen to, co lze zjistit z fakturace:

![Daňový přehled právnické osoby](screenshots/danovy-prehled--pravnicka-osoba.png)

- **Fakturované výnosy** = vystavené faktury podle data plnění (bez výzev k úhradě a stornovaných), po měsících.
  Faktura s plněním v prosinci patří do prosince, i když je zaplacená v lednu. Vedle je pro informaci **Uhrazeno**
  (přijaté platby).
- **Limity**: obrat pro DPH (2 000 000 Kč a 2 536 500 Kč, jen pokud firma není plátcem) a obrat **mikro účetní
  jednotky** (22 000 000 Kč od roku 2026). Obrat je jen jedno ze tří kritérií (aktiva, obrat, zaměstnanci) –
  o kategorii rozhoduje překročení dvou ze tří ve dvou letech po sobě. Od 80 % hranice mikro se ukáže i limit
  malé účetní jednotky.
- **Pro informaci**: sazba daně z příjmů právnických osob (21 %), srážková daň z podílu na zisku (15 %), hranice
  záloh na daň, lhůty daňového přiznání a limity mikro účetní jednotky – s odkazem na zákon po najetí myší.
- **Odhad za celý rok** přepočte dosavadní výnosy na 12 měsíců pro porovnání s limity.
- Daňový profil, výsledek ani rozpis se nezobrazují; **Parametry roku** ukazují jen hodnoty pro právnickou osobu.
