# Výzvy k úhradě

Rozhodnutí: [ADR 0008](../adr/0008-vyzva-k-uhrade-jako-document.md).

## Model

Výzva je řádek `document` s `type = 'proforma'` a `direction = 'issued'` – sdílí položky, kalkulátor, snapshoty,
zámek odesláním, PDF a hash s fakturou. Rozdíly v entitě `Document`:

- `taxable_supply_date` zůstává `NULL` (`defaultTaxableSupplyDate()` – výzva není daňový doklad), u faktury = datum vystavení;
- `period_from` / `period_to` (obě, nebo žádné; konec ≥ začátek) – období plnění, i u faktury; do `canonicalData`
  (hash) jen když je vyplněné, takže hash starších dokladů se nemění;
- řada musí být typu dokladu (`invoice.series_type_mismatch`, v mapperu pole `seriesId`).

Výchozí řada **VU** `{YY}31{NNNNNN}` (`NumberSeries::defaultProformaSeries`, `CompanyDefaults`, migrace
`Version20261108171821` pro stávající firmy).

## Oddělení od faktur

- `DocumentRepository::get()` u vydaných dokladů bez `$type` vrací **jen fakturu** – služby faktur výzvu nenačtou
  (NotFound). Služba, která výzvu podporuje, dostane druh `Application\Invoice\IssuedDocumentKind`
  (`Invoice` | `PaymentRequest`; adaptéry nesmí znát `DocumentType`) a předá ho repozitáři. Podporuje ji: koncept, úprava,
  vystavení, smazání, detail, seznam, PDF, historie odeslání, poznámka, štítky, kategorie, označení odesláno,
  odemknutí, obnovení dodavatele, zrušení, platby, e-maily.
- Reporty filtrují účetní doklady přes `Infrastructure\Persistence\AccountingDocuments` – výzva ani její platby
  do nich nevstupují ([prijmy-a-vydaje.md](prijmy-a-vydaje.md)).

## Zrušení a smazání

- **Zrušení** = `Document::cancel` (stav `cancelled`, jako storno faktury): u výzvy důvod nepovinný, jen bez plateb
  (`proforma.cancel.has_payments`), audit `proforma.cancelled`; služba `CancelInvoiceHandler` s druhem. Opravný
  doklad nevzniká. PDF zrušené výzvy se při stažení vykreslí ze snapshotu s vodoznakem **ZRUŠENO**
  (`InvoicePdfService::render` / `archived`) – archivovaný soubor ani `pdf_file_id` se nemění (zamčený doklad).
- **Smazání** (`DeleteInvoiceHandler`, soft delete s vrácením čísla jako u faktury) navíc u výzvy odmítne odeslanou
  (`proforma.delete.sent`, i po odemknutí) a výzvu, na jejíž VS čeká nespárovaný příchozí pohyb
  (`BankTransactionRepository::hasUnmatchedIncoming`, `proforma.delete.pending_transaction`).

## Úhrada a faktura z výzvy

- Platby výzvy: `RecordPaymentHandler` / `DeletePaymentHandler` s druhem `PaymentRequest`, bankovní párování
  (`listOpen` bere vydané doklady všech typů, vyřízené výzvy – `settled_at` – vynechá; `AssignBankTransactionHandler`
  načte fakturu nebo výzvu).
- Po každém zápisu platby (ruční, `markAsPaid`, přiřazení i automatické párování při importu a „Spárovat“) volá
  služba `IssueInvoiceFromProformaHandler::afterPayment` – u výzvy nově uhrazené celé a se zapnutým
  `company.proforma_auto_invoice` vystaví fakturu v téže transakci. Překážka (`blockingReason`: `no_series`,
  `customer_changed` = jiné IČO kontaktu) platbu neruší: audit `proforma.invoice_failed`, výzva čeká
  (`DocumentRepository::listAwaitingInvoice`, upozornění na přehledu a v detailu, u plátce lhůta 15 dnů).
- Vystavení (`issue`): `DocumentRepository::lock` (flush + `refresh` s `PESSIMISTIC_WRITE` – souběžná platba
  nevystaví druhou fakturu), koncept faktury z `DraftData` výzvy (kontakt → aktuální snapshot, výchozí řada faktur,
  datum vystavení = dnes nebo zadané, splatnost = vystavení, VS výzvy, období, štítky), `Document::linkProforma`,
  číslo, `issue(…, $taxableSupplyDate)` – plátce: den úhrady, která výzvu doplatila (ruční po částečné úhradě
  první úhrada, bez úhrady konec období nebo datum vystavení), `Document::settleWith` (vazba oběma směry,
  `settled_at`, `settled_amount`, platby `Payment::moveTo` na fakturu), PDF, audit `document.issued` (faktura,
  `proformaId`) a `proforma.invoice_issued`.
- Vyřízená výzva je zamčená (`isLocked`), nepřijme platbu ani zrušení (`proforma.settled`); `MutableAfterLock`
  povoluje na zamčené výzvě jen vazbu a vyřízení.
- Storno (`CancelInvoiceHandler::reopenProforma`) i smazání faktury z výzvy: `Document::reopenFrom` vrátí platby na
  výzvu, zruší vazbu a vyřízení, audit `proforma.reopened`; fakturu jde vystavit znovu ručně (automat ne).
- PDF faktury z výzvy (`InvoiceDto::isFromProforma`): „Na základě výzvy k úhradě č. …“, uhrazená „Uhrazeno –
  neplaťte“ bez QR, u plátce titulek „Faktura – daňový doklad“. Ostatní faktury beze změny (shodná regenerace).

## E-maily

Šablony výzvy a faktury z výzvy viz [emaily.md](emaily.md#zástupné-symboly). `PrepareInvoiceEmailQuery`,
`SendInvoiceEmailHandler`, `ListDocumentDeliveriesQuery`, `MarkInvoiceSentHandler`, `UnlockInvoiceHandler` dostávají
druh dokladu. Automatické odeslání faktury (`company.proforma_auto_send_invoice`):
`IssueInvoiceFromProformaHandler` zařadí automaticky vystavenou fakturu do fronty v paměti
(`ProformaInvoiceMailService::queue`), služba, která zapsala platbu (`RecordPaymentHandler`,
`AssignBankTransactionHandler`, `MatchBankTransactionsHandler`, `ImportBankStatementHandler`), ji po commitu odešle
(`dispatch`) přes `SendInvoiceEmailHandler` se šablonou `invoice_from_proforma`. Limity `PerAction` (20 na akci)
a `PerHour` (100 za hodinu na firmu, `MailRepository::countEmailsSince`); bez SMTP, nad limitem nebo při chybě se
nic nevrací zpět – faktura zůstane neodeslaná (`listUnsentFromProforma`, upozornění na přehledu, `sendPending`),
neúspěšné SMTP je v historii odeslání, ostatní důvody v auditu `document.auto_send_skipped`.

## UI

Jeden `InvoicePresenter`, persistentní parametr `kind` (`invoice` | `proforma`) je pevný v routách `faktury/…`
a `vyzvy/…` (`RouterFactory`; faktury jsou první, takže odkaz bez `kind` je vždy faktura). Odkazy z jiných
presenterů na výzvu musí předat `kind: proforma`, layout předává `kind` výslovně (persistentní parametr by jinak
z výzvy přenesl `proforma` i do menu Faktury). Texty, které se liší, jsou v `ui.proforma.*` (šablony
`$t = 'ui.proforma.' | 'ui.invoice.'`, presenter `text()`).

PDF: tatáž šablona `Pdf/v1/invoice.latte` – u `type = proforma` titulek „Výzva k úhradě“, bez DUZP, patička
`pdf.proforma.*`; název souboru `vyzva-k-uhrade-<číslo>.pdf` (`InvoicePdfService::filename`).

## API a MCP

`list_payment_requests`, `get_payment_request`, `create_payment_request`, `update_payment_request`,
`delete_payment_request`, `issue_payment_request`, `cancel_payment_request` (důvod nepovinný), `get_payment_request_pdf`,
`record_payment_request_payment`, `delete_payment_request_payment`, `issue_invoice_from_payment_request` (`issueDate`;
409 když už faktura je), `update_payment_request_settings` (jen REST, `autoInvoice`, `autoSendInvoice`),
`prepare_payment_request_email`, `send_payment_request_email`, `list_payment_request_deliveries`,
`mark_payment_request_sent`, `unlock_payment_request`, `send_pending_payment_request_invoices` – cesta
`/companies/{companyId}/payment-requests`, stejné vstupy (`InvoiceInputs::invoice()` s `periodFrom`/`periodTo`)
a výstup (`InvoiceDto` s `type`, `periodFrom`, `periodTo`) jako faktury, scopes `invoices:read/write`.

## Testy

`tests/Integration/PaymentRequestTest.phpt` (řada, číslo a VS, DUZP, období, PDF, oddělení od faktur, REST),
`tests/Integration/PaymentRequestCancelTest.phpt` (zrušení, razítko, smazání poslední / odeslané / s čekající platbou),
`tests/Integration/PaymentRequestMailTest.phpt` (šablony podle typu a stavu, odeslání výzvy, automatické odeslání
faktury po commitu, bez SMTP, limit na akci, hromadné odeslání, REST), E2E `payment-request-mail.spec.ts`,
`tests/Integration/PaymentRequestSettlementTest.phpt` (automatická i ruční faktura, převod plateb, banka, storno
faktury, vypnutý automat, jiné IČO, plátce DPH, PDF, REST),
`tests/Integration/NonAccountingDocumentsTest.phpt` (výzvy mimo reporty), E2E `tests/e2e/specs/payment-request.spec.ts`.
