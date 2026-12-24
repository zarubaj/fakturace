# Číselné řady

> Smazání poslední vystavené neodeslané faktury (`DeleteInvoiceHandler`) vrátí čítač období o 1 zpět
> (`NumberAllocator::release`); doklad zůstává v DB s `deleted_at` a původním číslem v `deleted_number`, sloupec
> `number` se uvolní (unikátní index). Jiné než poslední číslo se vrátit nedá (`invoice.delete.not_last`).

Kód: `app/Model/NumberSeries/` (`NumberFormat`, `NumberAllocator`, `NumberSeries`), úložiště čítačů
`Infrastructure/Persistence/DbalNumberSeriesCounterStore`.

## Formát

Placeholdery `{YYYY}`, `{YY}`, `{MM}` a právě jeden blok `{N…N}` (2–8 znaků); ostatní znaky jsou literál.
Variabilní symbol = všechny číslice čísla v pořadí, nejvýše 10 – delší formát se odmítne při uložení řady.

| Formát | Datum | Pořadí | Číslo | VS |
| --- | --- | --- | --- | --- |
| `{YY}11{NNNNNN}` (výchozí FV) | 1. 3. 2026 | 1 | `2611000001` | `2611000001` |
| `FV-{YYYY}/{MM}-{NNN}` | 15. 3. 2026 | 7 | `FV-2026/03-007` | `202603007` |

Validace: roční nulování vyžaduje `{YYYY}`/`{YY}`, měsíční navíc `{MM}`; formát nesmí kolidovat s jinou aktivní
řadou téhož typu (stejný regulární vzor); řadě s přidělenými čísly nejde změnit formát ani ji smazat.

## Přidělení čísla (`NumberAllocator::allocate`)

1. `period_key` z **data vystavení dokladu** (`2026`, `2026-03`, `all`) – faktura s datem 31. 12. 2025 vystavená
   v lednu 2026 dostane další číslo řady 2025.
2. V transakci vystavení `INSERT … ON DUPLICATE KEY` a `SELECT … FOR UPDATE` na `number_series_counter` –
   souběžná vystavení se seřadí (test `tests/Integration/ConcurrencyTest.phpt`).
3. `next = last_number + 1`; obsazené číslo (ručně zadané dříve) se přeskočí (max. 1 000×).
4. Uloží se `last_number` a číslo + VS na doklad – vše v jedné transakci s vystavením; chyba = rollback,
   číslo se nespotřebuje.

**Ruční číslo** musí odpovídat formátu i období data vystavení a být volné; čítač se nastaví na
`max(last_number, pořadí z čísla)`.

**Navázání na předchozí systém** (`SetLastNumberHandler`): poslední použité pořadí pro období, jen pokud
řada v tom období ještě nemá přidělené číslo.

**Náhled** (`PreviewNextNumberQuery`, potvrzovací dialog vystavení) nic nerezervuje.

## Řada výzev k úhradě

Výzvy k úhradě (`document_type = proforma`) mají výchozí řadu **VU** `{YY}31{NNNNNN}` (`NumberSeries::defaultProformaSeries`,
`CompanyDefaults`, stávajícím firmám migrace `Version20261108171821`). Číslo i VS se přidělují stejně jako u faktur;
VS výzvy (`{YY}31…`) se nepotká s VS faktur (`{YY}11…`) ani přijatých dokladů (`{YY}21…`). Doklad smí mít jen řadu
svého typu (`invoice.series_type_mismatch`). Viz [vyzvy-k-uhrade.md](vyzvy-k-uhrade.md).

## Řady přijatých dokladů

`number_series.direction` (`issued` / `received`). Řada přijatých dokladů (výchozí PF `{YY}21{NNNNNN}`, zakládá ji
`CompanyDefaults`, stávajícím firmám migrace) je společná pro přijaté faktury i účtenky –
`NumberSeriesRepository::findDefault(…, DocumentDirection::Received)` typ dokladu nefiltruje. Číslo se přiděluje
k `received_at`; výchozí řada je výchozí jen v rámci směru. Viz [prijate-doklady.md](prijate-doklady.md).
