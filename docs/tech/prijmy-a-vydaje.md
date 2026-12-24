# Příjmy a výdaje, peněžní deník

## Výpočet (`Application\Finance\CashJournalService`)

Peněžní princip, CZK. Podklady čte `FinanceReadModel` (DBAL, `Infrastructure\Persistence\DbalFinanceReadModel`):

1. **Úhrady** (`payment`) vydaných i přijatých dokladů mimo koncepty a smazané, podle `paid_on`; částka
   `native_amount` (u cizí měny skutečně připsané / stržené Kč). Rozpočítání na kategorie podle vah
   `itemWeights` = součet `line_total_with_vat` položek po kategoriích (položka, jinak hlavička); poslední podíl
   dostane zbytek po zaokrouhlení.
2. **Pohyby bez dokladu**: `bank_transaction.match_status = categorized` (kategorie) a `unmatched` (řádky
   `kind = uncategorized`, do součtů se nepočítají). Pohyb v cizí měně → kurz ČNB ke dni zaúčtování.

Sloupec podle `TaxTreatment`: `taxable` → daňový, `non_taxable` a `personal` → nedaňový, `transfer` → průběžná
položka (se znaménkem). Bez kategorie = daňový. U přijatého dokladu `tax_deductible` přepíše daňový ↔ nedaňový.

`JournalTotalsDto::$taxableResult` = daňové příjmy − daňové výdaje. `IncomeExpenseStatsQuery` sčítá řádky po
kategoriích (podíl na součtu směru) a měsících (bez převodů a pohybů k zařazení). `TaxYearService` přidává do
`TaxOverviewDto::$actualExpenses` daňové výdaje roku do data přehledu (jen informace).

## Jen účetní doklady (ADR 0008)

Do reportů vstupují jen **účetní doklady** a jejich platby: podmínka `Infrastructure\Persistence\AccountingDocuments::condition()`
(typ z `DocumentType::accountingValues()` – faktura, daňový doklad, opravný doklad, účtenka; ne koncept, ne smazaný).
Výzva k úhradě (`proforma`), nabídka a objednávka nevstupují nikam, ani jejich platby – příjem se projeví až fakturou.
Podmínku používají `DbalFinanceReadModel` (úhrady deníku a statistiky, souhrn přehledu přes
`DoctrineDocumentRepository::stats`) a `DbalIncomeSource` (Daňový přehled: příjmy, obrat, roky); reportové SQL ji
nesmí psát ručně. Hlídá `tests/Integration/NonAccountingDocumentsTest.phpt` – nový report do něj přidat.

## Služby a API

| Služba | REST | MCP | Scope |
| --- | --- | --- | --- |
| `IncomeExpenseStatsQuery` | `GET /companies/{c}/finance/stats?year&month` | `get_income_expense_stats` | expenses:read |
| `CashJournalQuery::handle` | `GET /companies/{c}/finance/journal?year&month&from&to&categoryId&bankAccountId` | `list_cash_journal` | expenses:read |
| `CashJournalQuery::csv` | `GET /companies/{c}/finance/journal.csv?…` | `export_cash_journal` | expenses:read |

PDF deníku (A4 na šířku) vykresluje web (`FinancePresenter::actionExport`, šablona `Finance/journalPdf.latte`,
`PdfRenderer` s `PdfOptions::$landscape`).

## UI

`FinancePresenter`: `/prijmy-a-vydaje` (dlaždice, graf po měsících v SVG, kategorie s podílem, odkaz do deníku),
`/penezni-denik` (filtr rok / měsíc / kategorie / účet, zvýraznění pohybů k zařazení), `/penezni-denik/export/csv|pdf`.
