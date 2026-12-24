# Banka – výpisy a párování plateb

**Finance → Banka** ukazuje pohyby na bankovních účtech firmy. Pohyby se do aplikace dostanou **importem výpisu**
z internetového bankovnictví; příchozí platby se pak přiřadí k vystaveným fakturám – automaticky, nebo ručně.

## Import výpisu

1. V internetovém bankovnictví stáhněte výpis za zvolené období. U mBank: **Historie → Export**, formát
   **ABO / GPC** (soubor `.gpc`).
2. V aplikaci klikněte na **Importovat výpis** a vyberte soubor.
3. Účet se najde sám podle čísla účtu ve výpisu (musí být založený v [nastavení](nastaveni-firmy.md)).
   Formát se rozpozná automaticky; obojí můžete zvolit i ručně.

![Import výpisu](screenshots/banka--import.png)

- Pohyby, které už jsou importované, se při dalším importu **přeskočí** – výpisy se mohou překrývat, nic se nezdvojí.
- Po importu se zobrazí jen pohyby z tohoto výpisu; **Zobrazit vše** filtr zruší.
- Výpis z jiného účtu, než jste vybrali, nebo účet, který ve firmě nemáte, aplikace odmítne.
- Podporovaný formát je zatím **ABO / GPC** (mBank a další české banky). Další formáty přibudou.

![Pohyby na účtu](screenshots/banka--pohyby.png)

Dole jsou **Poslední importy** s obdobím, konečným zůstatkem a počty nových, duplicitních a spárovaných pohybů;
**Všechny importy** zobrazí celou historii.

## Stav párování

| Stav | Význam |
| --- | --- |
| nespárováno | platba zatím není přiřazená k dokladu |
| částečně | přiřazená je jen část částky |
| spárováno | celá částka je přiřazená k jednomu nebo více dokladům |
| nesouvisí | platbu jste označili jako nesouvisející s doklady |

Příchozí platby se párují s **vydanými fakturami** a **[výzvami k úhradě](vyzvy-k-uhrade.md)** (uhrazená výzva
se vyřídí fakturou, na kterou platba přejde), odchozí s **přijatými doklady** ([Přijaté doklady](prijate-doklady.md)).

## Automatické párování

U účtu zapněte v **Nastavení → Bankovní účty** volbu **Automaticky párovat platby z výpisů**. Při importu se pak
příchozí platba sama přiřadí k faktuře, když:

- variabilní symbol platby se shoduje s VS faktury (na úvodních nulách nezáleží),
- faktura je vystavená, není stornovaná ani zaplacená a je ve stejné měně jako účet,
- částka platby se **přesně** rovná tomu, co na faktuře zbývá uhradit,
- takovou fakturu najde aplikace právě jednu.

Stejně se párují **odchozí platby** s přijatými doklady (VS dodavatele a částka k úhradě). Navíc:

- **Platba kartou bez VS** se spáruje s přijatým dokladem placeným **kartou**, když sedí částka a datum nákupu
  (±1 den). Vypnout to jde v **Nastavení → Bankovní účty → Párování plateb**.
- **Doklad v cizí měně** zaplacený z korunového účtu: stačí shodný VS a částka v Kč do ±5 % od přepočtu kurzem ČNB.
  Doklad se označí jako celý uhrazený, do výdajů se počítá skutečně stržená částka v Kč.
- Když sedí víc dokladů, nespáruje se nic – vyberete ručně.
- Účet protistrany se uloží ke kontaktu dokladu, příště ho aplikace pozná.

Faktura se tím označí jako zaplacená s datem platby z výpisu. Když platba nesedí (jiná částka, chybí VS, překlep),
zůstane nespárovaná a přiřadíte ji ručně.

Tlačítko **Spárovat** projde nespárované platby znovu – hodí se, když fakturu vystavíte až po importu výpisu.
Funguje i u účtů bez automatického párování.

## Ruční přiřazení

Klikněte na pohyb. V části **Přiřadit k faktuře** jsou otevřené doklady (u odchozí platby přijaté doklady), nahoře ty
se shodným VS, odpovídající částkou a účtem protistrany (štítky **VS**, **částka** a **účet**).

![Přiřazení platby k faktuře](screenshots/banka--prirazeni.png)

- **Přiřadit** u faktury použije zbytek platby, nejvýše tolik, kolik na faktuře zbývá uhradit.
- **Přiřadit jinou částkou** – jedna platba může uhradit **více faktur** (každou svou částkou) a jedna faktura
  může být uhrazená více platbami.
- Přiřazení zrušíte křížkem u faktury; úhrada faktury se přepočítá.
- **Nesouvisí s fakturami** pohyb vyřadí z párování, **Vrátit k párování** ho vrátí.

Na faktuře se platba z výpisu ukáže se štítkem **z výpisu** (odkaz na pohyb). Smazat ji jako ruční platbu nejde –
zrušte přiřazení v Bance. Více o platbách: [Platby a stav úhrady](platby.md).

Haléřové rozdíly se automaticky nepárují – přiřaďte je ručně.

## Platby bez dokladu

Daň, pojistné, poplatek, osobní výběr nebo převod mezi vlastními účty zařadíte v detailu pohybu do kategorie
(**Zařadit bez dokladu**), opakující se platby za vás zařadí **pravidla plateb** – viz
[Kategorie a pravidla plateb](kategorie-a-pravidla.md#platby-bez-dokladu). Zařazené pohyby mají stav **zařazeno**
a pod ním kategorii.

![Zařazené pohyby](screenshots/banka--zarazene.png)

## Přijatý doklad z platby

U odchozí platby, ke které ještě nemáte doklad, klikněte na **Vytvořit přijatý doklad**. Otevře se editor
předvyplněný z pohybu (dodavatel podle účtu protistrany, datum, VS, částka); doplňte číslo dokladu dodavatele
(u platby kartou vznikne účtenka) a uložte – doklad se zaeviduje a rovnou spáruje s platbou.
