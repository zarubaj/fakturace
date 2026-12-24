# Přijaté doklady

Rozhodnutí: [ADR 0007](../adr/0007-prijaty-doklad-jako-document.md).

## Model

Přijatý doklad je `document` s `direction = received` a typem `invoice` (přijatá faktura) nebo `receipt` (účtenka).
Položky, souhrn DPH, platby a snapshoty se sdílí s vydanými doklady; u přijatého je `supplier_*` **dodavatel**
(z kontaktu nebo inline), `supplier_bank_*` jeho účet pro úhradu (z výchozího účtu kontaktu nebo zadaný)
a `customer_*` naše firma.

| Sloupec | Význam |
| --- | --- |
| `direction` | `issued` / `received` (index `company_id, direction, status, issue_date`) |
| `supplier_number` | číslo dokladu dodavatele – povinné u faktury (evidenční číslo pro KH B.2) |
| `issue_date`, `taxable_supply_date`, `received_at`, `due_date` | vystavení, DUZP (= DPPD), přijetí, splatnost (u účtenky = vystavení) |
| `vat_deduction_period` | `YYYY-MM` = pozdější z měsíce DUZP a přijetí (§ 73 ZDPH) – jen uloženo |
| `vat_deductible`, `vat_deduction_ratio`, `reverse_charge` | údaje pro budoucí odpočet DPH |
| `tax_deductible` | přepis daňové uznatelnosti kategorie (`NULL` = podle kategorie) |
| `vat_mode = with_vat`, `prices_include_vat` | DPH po položkách; ceny zadané s DPH |
| `declared_total` | celkem podle dokladu dodavatele – `Document::declaredTotalDifference()` (> 1 Kč = varování) |
| `number`, `number_series_id` | interní číslo z řady přijatých dokladů (`number_series.direction = received`, výchozí PF `{YY}21{NNNNNN}`, sdílí faktury i účtenky) |

- `Document::__construct(…, ReceivedData)` / `updateReceived()` – obsah konceptu i zaevidovaného dokladu
  (stornovaný ne). `record()` – draft → `issued` („zaevidováno“), číslo přiděluje `NumberAllocator` k datu přijetí.
  Žádný zámek ani PDF; `DocumentImmutabilityListener` u přijatého hlídá jen `Document::ImmutableAfterRecord`.
- `DocumentCalculator::calculate(…, withVat: true, pricesIncludeVat)`: daň řádku = základ × sazba, nebo
  částka × sazba / (100 + sazba) u cen s DPH; souhrn po sazbách = součty řádků.
- Repozitář vrací ve výchozím stavu jen **vydané** doklady (`DocumentRepository::get(…, $direction = Issued)`,
  `DocumentFilter::$direction`, `listOpen`) – služby faktur přijaté doklady nevidí. Příjmy (Daňový přehled,
  dashboard, regenerace PDF) filtrují `direction = 'issued'`.

## Přílohy

`document_attachment` (N na doklad, `is_primary`, `sort_order`, `created_by`) → `stored_file` (`kind = attachment`),
soubor v úložišti `<účet>/<firma>/<rok>/attachments/<doklad>-<n>-<náhodný>.<přípona>`. `AttachmentService`: typ podle
prvních bajtů (`UploadFormats::detect`: PDF, JPEG, PNG přímo; HEIC/HEIF, AVIF a WebP se převedou na JPEG, pokud to
server umí – viz [Formáty nahrávaných souborů](#formáty-nahrávaných-souborů)), max. 10 MB a 10 příloh (`Document::MaxAttachments`). Odebrání smaže i soubor
a `stored_file`; smazání konceptu smaže jeho přílohy. Stažení `DownloadFile` (REST binárně, MCP vložený resource),
web `Expense:attachment` inline s `X-Content-Type-Options: nosniff`.

## Import ISDOC

`ImportDocumentsHandler` se směrem `received` (scope `expenses:write`) předá plán a uložení
`ReceivedImportService`: odběratel ve zdroji = firma (`import.document.customer_mismatch`), dodavatel → kontakt podle IČO
/ názvu (nový i s bankovním účtem ze zdroje, `Contact::learnBankAccount`), položky se sazbou DPH (je-li
`VATApplicable`), částka k úhradě ze zdroje = `declared_total` (rozdíl zaokrouhlení import nezastaví), cizí měna
s kurzem ČNB k DUZP, datum přijetí = dnes (nejdřív DUZP), doklad se zaeviduje do řady PF a původní soubor
(`stored_file.kind = import_source`) je příloha. Duplicita = IČO dodavatele + `supplier_number`
(`DocumentImportRepository::existingSupplierNumbers`).

## Služby a API

| Služba | REST (`/companies/{c}/received-documents`) | MCP | Scope |
| --- | --- | --- | --- |
| `ListReceivedDocumentsQuery` | `GET ?type&status&paymentStatus&overdue&year&categoryId&contactId&query` | `list_received_documents` | expenses:read |
| `GetReceivedDocumentQuery` | `GET /{id}` | `get_received_document` | expenses:read |
| `SaveReceivedDocumentHandler` | `POST` (`record: true` = rovnou zaevidovat), `PUT /{id}` | `create_received_document`, `update_received_document` | expenses:write |
| `RecordReceivedDocumentHandler` | `POST /{id}/record` | `record_received_document` | expenses:write |
| `CancelReceivedDocumentHandler` | `POST /{id}/cancel` | `cancel_received_document` | expenses:write |
| `DeleteReceivedDocumentHandler` | `DELETE /{id}` (koncept, nebo zaevidovaný bez úhrad – číslo se vrátí řadě, je-li poslední) | `delete_received_document` | expenses:write |
| `DocumentAttachmentsHandler` | `POST /{id}/attachments` (`filename`, `content` base64), `GET …/{attachmentId}`, `DELETE …/{attachmentId}`, `POST …/{attachmentId}/primary` | `add_document_attachment`, `get_document_attachment` | expenses:write / read |
| `RecordReceivedPaymentHandler` | `POST /{id}/payments`, `DELETE /{id}/payments/{paymentId}` | `record_received_payment` | payments:write |

Vstup `ReceivedInputs::document()`: `type`, `contactId` / `supplier`, `supplierNumber`, data, `paymentMethodId`,
`supplierBankAccount`, symboly, `categoryId`, `taxDeductible`, `pricesIncludeVat`, `vatDeductible`,
`vatDeductionRatio`, `reverseCharge`, `declaredTotal`, `currency`, `exchangeRate`, `note`, `items[]` (`vatRate`
`21`/`12`/`0`/`none`, `categoryId`). Tok pro AI asistenta: vytěžené hodnoty → `create_received_document` bez
`record` → uživatel zkontroluje a zaeviduje.

## UI

`ExpensePresenter` (`/prijate-doklady`): seznam s filtrem a upozorněním na doklady ke schválení, editor
(DPH po položkách, živý součet s DPH v `invoiceEditor.ts`), detail s rekapitulací DPH, úhradami a historií.

## Formáty nahrávaných souborů

Které obrázky aplikace přijme, záleží na knihovnách serveru a zjišťuje se za běhu – instalace bez Imagicku tak
funguje, jen nenabídne HEIC. `Application\Upload\ImageConverter` (`supportedSources()`, `convert()`) implementuje
`Infrastructure\Image\CompositeImageConverter` nad `ImagickImageConverter` (formáty z `Imagick::queryFormats()`:
HEIC/HEIF, AVIF, WebP podle kodeků libheif) a `GdImageConverter` (WebP, AVIF podle `gd_info()`); převádí první,
který zdroj umí. `Application\Upload\UploadFormats` z toho skládá seznamy:

| Seznam | Ukládá přímo | Převádí (umí-li server) | Použití |
| --- | --- | --- | --- |
| `attachments()` | PDF, JPG, PNG | HEIC, AVIF, WebP → JPG (bílé pozadí místo průhlednosti) | přílohy přijatých dokladů |
| `logo()` | PNG, JPG | HEIC, AVIF, WebP → PNG (průhlednost zůstane) | logo firmy |

`normalize()` určí typ z obsahu (přípona se ignoruje; HEIF kontejner podle značek `ftyp`, AVIF i jako `mif1`
s kompatibilní značkou `avif`), převede ho a název souboru dostane příponu cílového formátu (`IMG_0001.HEIC` →
`IMG_0001.jpg`). Chyby: `attachment.invalid_type` / `company.logo_invalid_type` (s výčtem `%formats%`),
`attachment.heic_unsupported` a `attachment.format_unsupported` (známý formát, server ho neumí),
`attachment.invalid_image` / `company.logo_invalid_image` (poškozený obrázek). Formuláře berou atribut `accept`
i nápovědu ze stejného seznamu (`Presentation\UI\UploadField`), API klient ho zjistí operací `get_upload_formats`
(`GET /upload-formats`, `{attachments: [...], logo: [...]}` s `mime`, `label`, `extensions`, `convertedTo`).

Docker image (vývojový i produkční, `docker/php-setup.sh`) mají Imagick s ImageMagick 7 a kodeky libheif (libde265,
aom), takže umí všechny formáty; testy (`UploadFormatsTest`, `ImageConvertersTest`, `AttachmentTest`) části, které
server neumí, přeskočí.
