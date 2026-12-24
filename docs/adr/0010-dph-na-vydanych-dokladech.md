# 0010 – DPH na vydaných dokladech: režimy místo strategie, PDF v2, opravný daňový doklad

**Stav:** přijato, implementováno

**Rozhodnutí**

- **Režim DPH** je výčet na dokladu (`none`, `with_vat`, `reverse_charge`, `eu_reverse_charge`, `outside_scope`,
  `exempt`) vybraný podle stavu k DUZP a odběratele; sazby jsou na položkách a platí k DUZP (legislativní parametry
  `vat.rate.*`). Bod rozšíření `VatStrategy` / `NoVat` je zrušený – DPH není výpočetní strategie, ale
  parametry jediného výpočtu v `DocumentCalculator` (sazba řádku, ceny bez / s DPH, kurz pro částky v Kč).
- Vydané doklady zadávají ceny **jen bez DPH**; ceny s DPH zůstávají přijatým dokladům. B2C fakturace s cenami
  vč. DPH je mimo rozsah.
- **PDF v2** – nová verze šablony (daňový doklad, rekapitulace, texty režimů); vystavené doklady si nesou verzi, v1
  zůstává pro regeneraci starých dokladů beze změny vzhledu.
- **Opravný daňový doklad** je typ `correction` v tabulce `document` (jako výzva v [ADR 0008](0008-vyzva-k-uhrade-jako-document.md)):
  vlastní řada OD, záporné ceny a součty, jednosměrná vazba na fakturu, vrácení peněz zápornou platbou. Odeslanou
  fakturu plátce nejde stornovat – opravu řeší výhradně ODD. Název „dobropis“ se nepoužívá.
- **Reporty**: příjmy, výdaje s odpočtem a obrat (§ 4a) bez DPH přes `AccountingDocuments::taxBaseRatio()`; přehled
  DPH je jen podklad bez exportů (přiznání, kontrolní a souhrnné hlášení se podávají mimo aplikaci).

**Zvažované alternativy**

- *Ponechat `VatStrategy` a přidat `WithVat`* – režimy se liší náležitostmi, texty a reporty, ne výpočtem; strategie by
  jen skrývala `if` nad stejnými parametry.
- *Upravit šablonu v1* – změnila by vzhled regenerovaných PDF starších dokladů (neměnnost, ADR 0006).
- *Opravný doklad jako storno + nová faktura* – zákon vyžaduje u odeslaného daňového dokladu opravný doklad (§ 42–45)
  s odkazem na původní doklad a důvodem.
