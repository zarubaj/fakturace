# DPH – plátce a identifikovaná osoba

Aplikace fakturuje neplátcům, plátcům DPH i identifikovaným osobám. O tom, jak se doklad vystaví, rozhoduje
**stav vaší firmy vůči DPH ke dni uskutečnění zdanitelného plnění (DUZP)** – ne datum vystavení.

## Registrace k DPH

V **Nastavení → Firma** je sekce **DPH**: od kterého dne jste plátcem (nebo identifikovanou osobou) a případně do kdy.
Podrobně v [Nastavení firmy](nastaveni-firmy.md#dph--registrace-plátce-a-identifikované-osoby).

![Registrace k DPH](screenshots/dph--registrace.png)

- Datum registrace zadáváte podle rozhodnutí finančního úřadu – Registr plátců DPH ho neuvádí. DIČ se v registru
  ověří (nový plátce se tam objeví se zpožděním).
- Zrušení registrace = **Ukončit** s posledním dnem; opětovná registrace = nová registrace od data.
- Změnu, která by změnila režim už vystavených faktur, aplikace odmítne.

## Faktura plátce

![Editor faktury plátce](screenshots/dph--faktura-editor.png)

- Pole **DUZP** (prázdné = datum vystavení; u faktury s obdobím plnění konec období). Pod daty editor ukazuje, jaký
  jste k DUZP stav („K datu plnění …: Plátce DPH“).
- **Režim DPH** se vybere sám podle odběratele: tuzemsko s DPH, odběratel z EU s DIČ „daň odvede zákazník“,
  mimo EU „mimo předmět daně“. Ručně lze zvolit i přenesení daňové povinnosti v tuzemsku nebo osvobození (s důvodem).
- U položek je **sazba** (21 %, 12 %, 0 % nebo mimo DPH) – nabízí se sazby platné k DUZP. Ceny zadáváte bez DPH.
- Faktura s DUZP před registrací se i po registraci vystaví jako faktura neplátce.
- Koncept faktury plátce upozorní na **lhůtu 15 dnů** od DUZP pro vystavení daňového dokladu.
- Součet pod položkami (celkem, základ a DPH) počítá server stejně jako při uložení – včetně zaokrouhlení DPH.
- V seznamu faktur jde filtrovat podle **režimu DPH** (např. jen „daň odvede zákazník“ pro souhrnné hlášení).

![Detail faktury s DPH](screenshots/dph--faktura-detail.png)

PDF plátce má titulek **Faktura – daňový doklad**, DIČ, DUZP, sazby a rekapitulaci DPH (u cizí měny i v Kč).
Neplátce a identifikovaná osoba v tuzemsku fakturují jako dřív („Neplátce DPH“, bez DIČ).

Fakturujete-li jako neplátce odběrateli s DIČ z jiného státu EU (typicky službu firmě), detail faktury upozorní, že
se do 15 dnů musíte registrovat jako **identifikovaná osoba**; po zadání registrace v Nastavení → Firma → DPH se
doklad vystaví v režimu „daň odvede zákazník“.

## Opravný daňový doklad

Odeslanou fakturu s DPH nejde stornovat. V detailu faktury zvolte **Další → Vystavit opravný doklad**, zadejte důvod
(např. „Sleva z ceny – reklamace“) – předvyplní se celá faktura se zápornými cenami. Při částečné opravě položky
upravte (opravný doklad smí částku jen snižovat) a vystavte ho; dostane číslo z řady **OD**. Opravné doklady najdete
v menu pod Fakturami. Odběrateli ho pošlete e-mailem – má vlastní šablonu „Opravný daňový doklad“ (Nastavení →
E-maily) s číslem opravované faktury a důvodem.

Rozdíl odběrateli vypořádáte jedním ze tří způsobů:

- **Vrácení na účet ručně** – v detailu opravného dokladu **Přidat platbu** s vrácenou částkou (kladně).
- **Vrácení z banky** – odchozí platba s variabilním symbolem opravného dokladu a stejnou částkou se po importu
  výpisu spáruje sama; jinak ji přiřadíte v detailu pohybu (kandidáti mají štítek „opravný doklad“).
- **Zápočet** – tlačítko **Započíst** odečte nevrácenou část z neuhrazené faktury téhož odběratele (i z opravované).
  Peníze se nehýbou; na obou dokladech vznikne platba s poznámkou o zápočtu. Zrušíte ho smazáním obou plateb.

## Výzvy k úhradě, pravidelné doklady, migrace

- Výzva plátce obsahuje DPH (částka k úhradě je s DPH), daňovým dokladem je až faktura po úhradě s DUZP = den úhrady.
  Pokud odběratel zaplatil ještě před vaší registrací, faktura se vystaví jako faktura neplátce.
- Šablona pravidelného dokladu má sazby položek a režim – použijí se jen v období plátcovství.
- Při migraci z jiného systému zadejte registraci k DPH **před importem** – doklad s DPH se převezme jen tehdy,
  když jste k jeho DUZP plátcem.

## Přijaté doklady a kontakty

- **Odpočet** DPH se uplatní jen u dokladu s DUZP v období plátcovství; jinak se nárok při uložení vypne.
- **Samovyměření** (služba od zahraničního dodavatele): DPH přiznáte vy, dodavateli platíte jen základ. Neplátce
  s takovou službou se musí registrovat jako identifikovaná osoba – aplikace na to upozorní.
- Kontakt s českým DIČ se ověří v **Registru plátců DPH**; nespolehlivý plátce je označený. U přijatého dokladu
  aplikace upozorní na ručení za DPH, když je dodavatel nespolehlivý nebo platíte na účet, který nemá zveřejněný.

## Přehled DPH

V menu **Finance → DPH** je přehled za měsíc nebo čtvrtletí: daň na výstupu po sazbách, plnění bez daně (do EU,
přenesení, osvobozená), samovyměření, odpočet a výsledná daň nebo nadměrný odpočet. Pod tím je podklad pro
**kontrolní hlášení** (doklady nad 10 000 Kč jednotlivě, ostatní souhrnně) a **souhrnné hlášení**.

![Přehled DPH](screenshots/dph--prehled.png)

Přehled je podklad, ne podání – přiznání a hlášení podáváte na Finanční správě sami (nebo přes účetní).

## Daňový přehled a peněžní deník

U plátce jsou příjmy, výdaje s nárokem na odpočet i obrat pro DPH **bez DPH**. Daňový přehled místo limitů
registrace sleduje limit obratu 15 000 000 Kč pro čtvrtletní zdaňovací období.
