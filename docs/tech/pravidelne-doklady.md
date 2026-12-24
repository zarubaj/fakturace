# Pravidelné doklady

Uživatelská nápověda: [pravidelne-doklady.md](../user/pravidelne-doklady.md).

## Model (`app/Model/Recurring`)

- `RecurringDocument` (`recurring_document`) – šablona: odběratel (kontakt, povinný), `output_type` (`proforma` |
  `invoice`), volitelná řada (jinak výchozí typu), měna, účet, způsob úhrady, splatnost, poznámky, kategorie, štítky,
  symboly; plán `interval_unit` (`month` | `year`) × `interval_count`, `starts_on`, `ends_on`, `max_occurrences`,
  `issue_offset_days` + `bill_in_arrears`, `issue_mode` (`draft` | `issue` | `issue_and_send`); stav `period_index`
  (zpracovaná období – vystavená i přeskočená), `occurrences` (vystavené doklady), `next_issue_on` (odvozený den
  příštího vystavení, NULL = ukončeno; index `active, next_issue_on` pro plánovač), `active`, `last_error`.
  Začátek a interval nejdou měnit po prvním období (`recurring.schedule_locked`).
- `RecurringDocumentItem` – položky (název se symboly, množství, jednotka, cena, kategorie).
- `RecurringSchedule` – období n = `starts_on` + n × interval (den v měsíci se drží, zkrácení na konec měsíce),
  konec = den před dalším; vystavení předem `od − offset`, pozadu `do + offset`.
- `PeriodPlaceholders` – `{obdobi}`, `{od}`, `{do}`, `{mesic}`, `{mesic_cislo}`, `{ctvrtleti}`, `{rok}`,
  `{dalsi_mesic}` z období (ne z data vystavení); neznámý symbol = chyba při uložení.
- `document.recurring_document_id` (SET NULL) + UNIQUE `(recurring_document_id, period_from)` – jedno období šablony
  = nejvýš jeden doklad.

## Vystavení (`Application\Recurring\IssueRecurringDocumentHandler::issueNext`)

Vlastní transakce, zámek šablony (`RecurringDocumentRepository::lock` – flush + refresh `FOR UPDATE`), příští
období, vstup jako z editoru (`InvoiceDraftMapper` – aktuální kontakt, výchozí účet / způsob úhrady / řada typu,
kurz ČNB) s texty po dosazení symbolů, datum vystavení = den běhu, splatnost = + `due_days`, období plnění; koncept
(`Document::linkRecurring`) a podle režimu vystavení (`IssueInvoiceHandler`, DUZP faktury plátce = konec období). `RecurringDocument::markIssued` posune plán, audit `recurring.document_issued`. Režim „vystavit
a odeslat“ pošle e-mail po commitu přes `ProformaInvoiceMailService::sendDocument` (limity a důvody jako u faktury
z výzvy). Výzva z šablony se dál chová podle [vyzvy-k-uhrade.md](vyzvy-k-uhrade.md) – faktura po úhradě přebírá
období.

## Plánovač (`RunRecurringDocumentsHandler`, `bin/console recurring:run`)

Šablony s `active = 1` a `next_issue_on <= den běhu` (všechny firmy, kontext CLI bez uživatele). Pro každou se
dohánějí zmeškaná období, nejvýše `CatchUpLimit` (12) za běh. `DomainError` (neaktivní kontakt, chybí řada,
ukončená šablona…) = `last_error` (kód) a `last_error_params` (parametry textu) + audit `recurring.failed`, šablona se neposune, ostatní běží dál. Cron viz
[provoz.md](provoz.md#plánovač-pravidelných-dokladů).

## Služby, API, MCP

`SaveRecurringDocumentHandler` (založení, úprava, smazání – `remove` smaže hned a vyčistí EntityManager, vazby
dokladů nuluje FK), `RecurringScheduleHandler` (pause, resume, skip), `ListRecurringDocumentsQuery` (seznam, detail,
náhled období, vystavené doklady), `IssueRecurringDocumentHandler::handle` („Vystavit nyní“). Operace
`list_recurring_documents`, `get_recurring_document`, `create_recurring_document`, `update_recurring_document`,
`delete_recurring_document`, `pause_recurring_document`, `resume_recurring_document`, `skip_recurring_period`,
`issue_recurring_document_now`, `preview_recurring_document`, `list_recurring_document_documents` – cesta
`/companies/{companyId}/recurring-documents`, scopes `invoices:read/write`.

## UI

`RecurringPresenter` (`/pravidelne`, `/pravidelne/nova`, `/pravidelne/<id>`, `/pravidelne/<id>/upravit`), menu
Pravidelné doklady, z detailu dokladu „Vytvořit pravidelný doklad“ (`?from=<id>&kind=`). Interval v UI jako počet
měsíců (1, 3, 6, 12, 24 – násobky 12 se uloží jako roky).

## Testy

Unit `tests/Unit/RecurringScheduleTest.phpt` (období, konce měsíců, předem/pozadu, symboly), integrační
`tests/Integration/RecurringDocumentTest.phpt` (validace, náhled, plánovač, idempotence, dohánění s limitem, konec
datem/počtem, přeskočení, pozastavení, chyba šablony, faktura plátce, koncept, výzva → faktura, smazání, REST),
E2E `tests/e2e/specs/recurring.spec.ts`.
