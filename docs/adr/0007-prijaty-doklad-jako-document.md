# 0007 – Přijatý doklad jako `document` se směrem; kategorie místo „činnosti“

**Stav:** přijato

Aplikace vede i evidenci faktur a účtenek od dodavatelů. Přijatý
doklad má stejnou strukturu jako vydaný (hlavička, položky, DPH, součty, platby, snapshoty stran), proto je to
**tatáž tabulka `document` se sloupcem `direction`** (`issued` / `received`) a typem `invoice` nebo `receipt`:

- sdílí se `DocumentCalculator` (nově s DPH po položkách), platby, párování s bankou, přílohy a kategorie;
- u přijatého je `supplier_*` dodavatel a `customer_*` naše firma, interní číslo z vlastní řady (`number_series.direction`,
  výchozí PF) a číslo dokladu dodavatele zvlášť (`supplier_number`);
- přijatý doklad se po zaevidování **nezamyká** – listener hlídá jen interní číslo a identitu;
- riziko záměny směrů řeší repozitář: služby vydaných faktur dostanou přijatý doklad jen výslovně
  (`DocumentRepository::get(…, DocumentDirection::Received)`), dotazy příjmů filtrují `direction = 'issued'`.

Alternativa – samostatná tabulka `received_document` – by zdvojila položky, platby, DPH souhrn i párování.

Členění příjmů a výdajů se jmenuje **kategorie** (`finance_category`, druh + daňový režim), ne „činnost“: v POHODĚ
a Money je činnost analytické členění vedle střediska a zakázky, kdežto kategorie odpovídá předkontaci daňové
evidence (daňový / nedaňový / osobní / průběžná položka). Projekty a zakázky zůstávají štítkům.
Podrobnosti: [prijate-doklady.md](../tech/prijate-doklady.md), [kategorie-pravidla.md](../tech/kategorie-pravidla.md).
