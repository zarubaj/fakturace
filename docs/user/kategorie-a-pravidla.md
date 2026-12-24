# Kategorie příjmů a výdajů a pravidla plateb

Kategorie říká, **co** příjem nebo výdaj je (prodej služeb, software, sociální pojištění…) a **jak se daňově
posuzuje**. Z kategorií se počítají statistiky příjmů a výdajů a sloupce peněžního deníku (daňová evidence).

Najdete je v **Nastavení → Kategorie**.

![Kategorie](screenshots/kategorie--seznam.png)

## Výchozí sada

Každá firma má předem připravené kategorie (štítek **výchozí**):

| Kategorie | Směr | Daňový režim |
| --- | --- | --- |
| Prodej služeb, Prodej zboží, Ostatní příjmy | příjem | daňový |
| Osobní vklad | příjem | osobní |
| Materiál a zboží, Software a služby online, Provozní režie, Cestovné a doprava, Služby a subdodávky, Bankovní poplatky | výdaj | daňový |
| Reprezentace, Pořízení majetku | výdaj | nedaňový |
| Sociální pojištění OSVČ, Zdravotní pojištění OSVČ, Daň z příjmů, DPH (platba / vratka) | příjem i výdaj (platba i vratka) | nedaňový |
| Osobní výběr | výdaj | osobní |
| Převod mezi vlastními účty | příjem i výdaj | průběžná položka |

Výchozí kategorii nejde smazat – můžete ji přejmenovat, přesunout do skupiny, změnit barvu nebo ji deaktivovat.

## Daňový režim

- **daňový** – příjem nebo výdaj vstupuje do základu daně,
- **nedaňový** – nevstupuje (zálohy na sociální a zdravotní pojištění OSVČ, daň z příjmů, reprezentace, DPH…),
- **osobní** – výběr peněz pro osobní potřebu nebo vklad vlastních peněz do podnikání,
- **průběžná položka** – převod mezi vašimi účty (není příjem ani výdaj).

## Skupiny

Kategorie můžete seskupit (např. skupina **Kancelář** s kategoriemi **Telefon a internet**, **Nájem**).
**Nová skupina** založí skupinu, tlačítko **+** u skupiny do ní přidá kategorii.

![Nová kategorie](screenshots/kategorie--nova.png)

- Skupina se na doklad ani pohyb nepřiřazuje – vybírá se vždy kategorie.
- Kategorie ve skupině **převezme směr a daňový režim skupiny**; změna skupiny se propíše do všech jejích kategorií.
- Ve výběru kategorie (faktura, přijatý doklad, banka) jsou kategorie seskupené podle skupin, takže dvě kategorie
  stejného jména v různých skupinách rozlišíte.
- Vlastní kategorii, která se nikde nepoužívá, smažete ikonou koše; používanou deaktivujte (zmizí z výběru,
  na dokladech zůstane).

## Platby bez dokladu

Ne každá platba na účtu má doklad: zálohy na sociální a zdravotní pojištění, daň z příjmů, bankovní poplatky,
výběr hotovosti pro sebe, vklad vlastních peněz, převod na spořicí účet. Takový pohyb v [Bance](banka.md) otevřete
a v části **Zařadit bez dokladu** vyberte kategorii (případně poznámku). Pohyb dostane stav **zařazeno** a počítá se
do statistik a peněžního deníku podle daňového režimu kategorie.

**Převod mezi vlastními účty**: když máte v aplikaci oba účty, aplikace k převodu najde protipohyb (stejná částka,
opačný směr, do 2 dnů) a zařadí ho také – převod není příjem ani výdaj.

## Pravidla plateb

Opakující se platby (záloha na pojistné každý měsíc, daň, poplatky…) zařadí **pravidla plateb** – **Nastavení →
Pravidla plateb**. Pravidlo má podmínky (směr, účet firmy, protiúčet – `*` zastoupí cokoli, např. `721-*` pro daň
z příjmů na finanční úřad –, kód banky, variabilní / specifický / konstantní symbol, text zprávy nebo názvu protistrany,
částka od–do) a kategorii, do které pohyb zařadí.

![Pravidla plateb](screenshots/pravidla--seznam.png)

![Nové pravidlo](screenshots/pravidla--nove.png)

- Pravidla se použijí při **importu výpisu** na pohyby, které se nespárovaly s žádným dokladem, v pořadí podle
  čísla **Pořadí** (menší dřív; první vyhovující vyhraje).
- **Použít na nespárované pohyby** je projde znovu (třeba po založení nového pravidla).
- Pravidlo zařadí jen pohyby, pro které je jeho kategorie určená: **výdajová kategorie nezařadí příchozí platbu**
  a naopak. Pro platby od i na stejný osobní účet proto založte dvě pravidla – odchozí → *Osobní výběr*, příchozí →
  *Osobní vklad*. Když pohyb pravidlu vyhoví, ale kategorie pro něj není, aplikace na to po použití pravidel i po
  importu výpisu upozorní a vypíše, o která pravidla jde.
- V detailu pohybu tlačítko **Vytvořit pravidlo** předvyplní pravidlo z pohybu (protiúčet, VS, směr, kategorie).
- **Návrhy pravidel** dole na stránce předvyplní pravidla pro daň z příjmů a DPH (finanční úřad), sociální a zdravotní
  pojištění, výběr z bankomatu a převody na vaše další účty – zkontrolujte je a doplňte (např. variabilní symbol plátce
  pojistného nebo účet své zdravotní pojišťovny).

