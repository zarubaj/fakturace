# Import dokladů (migrace z jiného systému)

Jednorázové převzetí vydaných faktur z jiného systému – formát ISDOC (6.x i 5.x, `.isdoc`, `.isdocx`, ZIP).
Uživatelský popis: [docs/user/migrace.md](../user/migrace.md). Stránka `/migrace` (`ImportPresenter`) záměrně
není v hlavním menu – odkaz je v záhlaví Nastavení a u prázdného seznamu faktur.

## Tok importu

```
soubory (base64) → ImportDocumentsHandler (scope invoices:write)
  → DocumentSourceReader: pro každý soubor parser podle formátu / detect(), jinak SourceArchive (ZIP) a jeho
    soubory znovu přes parsery (nerozpoznané soubory v archivu se přeskočí) → list<SourceDocument>
  → ParsedDocument (Model\DocumentImport – nezávislé na formátu i směru: dodavatel + odběratel)
  → plan(): kontrola dokladu bez zápisu (směr, druh, měna, DPH, zálohy, součty přes DocumentCalculator,
    VS, kontakt, číselná řada, způsob úhrady, bankovní účet) → ImportPlan | chyba u dokladu
  → dryRun ? výsledek : transakce: document_import (dávka), kontakty, stored_file (původní soubor),
    Document jako koncept → flush → Document::issueImported() → NumberAllocator::registerExternal()
```

- **Chyba jednoho dokladu nezastaví ostatní** – vrací se u dokladu (`status = error`, `errorCode` + `errorParams`,
  texty `errors.import.*`). Chyba celého vstupu (base64, neznámý formát, směr) je 422.
- **Duplicita** = číslo, které firma už má (`document.number`, unikátní v rámci firmy), i opakované číslo v dávce.
  Opakovaný import je tak idempotentní; dávka bez jediného nového dokladu se neukládá (`importId = null`).
- **Náhled** (`dryRun: true`) běží stejným kódem bez zápisu; UI ho volá tlačítkem *Zkontrolovat* a formulář posílá
  AJAXem (Naja) s překreslením jen snippetu výsledku, takže soubory zůstanou vybrané pro *Importovat*.

## Doklad z importu

`Document::issueImported(ImportedIssue)` je obdoba `issue()` pro převzatý doklad:

- doklad se nejdřív uloží jako koncept (`updateDraft`) – trigger `document_item_before_insert` povoluje vkládat
  položky jen ke konceptu – a teprve pak přejde do `issued` jako **odeslaný a zamčený** (`sent_at`, `locked_at`, záznam
  `document_delivery` typu `import`), takže platí neměnnost jako u odeslaného dokladu (entita, listener, triggery);
- číslo a VS ze zdroje (VS ze `PaymentMeans`, jinak číslice čísla), DUZP ze zdroje, **snapshot dodavatele i
  odběratele ze zdroje** (ne z aktuální firmy / kontaktu), zaokrouhlení podle `PayableRoundingAmount`;
- součty počítá `DocumentCalculator` a výsledek se musí shodovat s `PayableAmount` zdroje (jinak
  `import.document.total_mismatch`); totéž po položkách (cena × množství, HALF_UP);
- `content_hash` jako u vystavení, `issued_at` = čas importu, `document.import_id` (dávka), `document.source_file_id`
  (původní soubor, `stored_file.kind = import_source`, cesta `<účet>/<firma>/imports/<dávka>/`);
- PDF se do archivu negeneruje (`pdf_file_id = null`) – `GetInvoicePdfQuery` ho vykreslí na vyžádání ze snapshotu
  šablonou `pdf_template_version` (`pdf:regenerate` doklady bez archivovaného PDF přeskakuje);
- číselná řada: první aktivní řada faktur (výchozí přednostně), jejímuž formátu a období data vystavení číslo
  odpovídá. `NumberAllocator::registerExternal()` posune čítač období na pořadí čísla (nikdy zpět), další doklad
  tak naváže. Čísla v jiném formátu zůstanou bez řady (a `isNumberTaken` je při přidělování přeskočí).

Stav úhrady se nepřenáší (ISDOC ho nenese) – platby přes `record_payment` nebo import výpisu a párování.

## Směr importu (vydané / přijaté)

`ImportDirection` (`issued`, `received`) je uložený v dávce. Parser vrací obě strany a o směru rozhoduje služba:
`issued` vyžaduje, aby dodavatel ve zdroji byl firma (IČO, bez IČO název). `received` (scope `expenses:write`)
vyžaduje, aby odběratelem byla firma; plán a uložení dělá `ReceivedImportService` – zaevidovaný přijatý doklad
v řadě PF, dodavatel → kontakt, původní soubor jako příloha, duplicita podle IČO dodavatele + čísla dokladu
([prijate-doklady.md](prijate-doklady.md#import-isdoc)). Výběr směru je v UI migrace (`?direction=received` z Přijatých
dokladů). Parsery ani registr se nemění.

## Přidání formátu

Formát = třída implementující `App\Model\DocumentImport\DocumentSourceParser`:

```php
interface DocumentSourceParser
{
	public function format(): string;                                  // stabilní kód: 'isdoc', 'pohoda-xml'…
	public function detect(string $content, string $filename): bool;   // levná kontrola (přípona, kořen XML…)
	public function parse(string $content, string $filename): array;   // non-empty-list<ParsedDocument>
}
```

1. Implementace do `app/Infrastructure/DocumentImport/` (bez stavu), vrací `ParsedDocument` s `ParsedParty`,
   `ParsedLine` (částky bez DPH v měně dokladu, `BigDecimal`) a `ParsedPayment`; chyby `DocumentParseError::of()`
   (kód `import.parse.*`). Formát s více doklady v souboru vrací více `ParsedDocument`.
2. Registrace v `config/services.neon` (sekce *import dokladů*) – `DocumentSourceReader` dostane všechny služby
   typu `DocumentSourceParser` (`typed()`); pořadí určuje prioritu autodetekce.
3. Překlad `ui.import.format.<kód>` a chybových kódů `errors.import.parse.*`.
4. Unit test s vymyšlenou fixture v `tests/Fixtures/<formát>/`.

Kód formátu se sám objeví ve výběru formátu v UI a v `enum` vstupu `import_documents` (REST/MCP).
Obecný kontejner (jiný archiv než ZIP) = implementace `SourceArchive`; kontejner konkrétního formátu (ISDOCX)
rozbaluje jeho parser – archivy se zkouší až po parserech.

## ISDOC (`IsdocParser`)

| Údaj | ISDOC |
| --- | --- |
| druh | `DocumentType` 1, 7 = faktura; 2 dobropis, 3 vrubopis, 4 zálohová, 5–6 k záloze (zatím odmítnuto) |
| číslo, UUID, data | `ID`, `UUID`, `IssueDate`, `TaxPointDate`, `PaymentMeans/Payment/Details/PaymentDueDate` |
| strany | `Accounting{Supplier,Customer}Party/Party`: `PartyIdentification/ID` (IČO, doplněné na 8 číslic), `PartyName/Name`, `PostalAddress` (ulice = `StreetName` + `BuildingNumber`), `PartyTaxScheme/CompanyID` (DIČ), `Contact` |
| položky | `InvoiceLines/InvoiceLine`: `InvoicedQuantity` (+ `unitCode`), `UnitPrice`, `LineExtensionAmount`, `LineExtensionTaxAmount`, `ClassifiedTaxCategory/Percent`, `Item/Description` |
| součty | `LegalMonetaryTotal`: `TaxExclusiveAmount`, `TaxInclusiveAmount`, `PayableRoundingAmount`, `AlreadyClaimedTaxInclusiveAmount` + `PaidDepositsAmount` (zálohy), `PayableAmount`; `TaxTotal/TaxAmount` |
| platba | `PaymentMeansCode` (10 hotovost, 31/42 převod, 48 karta, jinak „jiný“), `Details/ID` + `BankCode`, `IBAN`, `BIC`, symboly |

- Jmenný prostor `http://isdoc.cz/namespace/…` (2013 = 6.x); XML s `<!DOCTYPE>` se odmítá (XXE, entity),
  načítání s `LIBXML_NONET`.
- Cizí měna (`ForeignCurrencyCode` ≠ `LocalCurrencyCode`) zatím `import.parse.foreign_currency`.
- ISDOCX: hlavní dokument podle `manifest.xml` (`maindocument/@filename`), jinak jediný `.isdoc` v archivu;
  ukládá se celý balíček (včetně PDF přílohy) jako původní soubor.
- ZIP (`ZipReader`): nejvýše 1000 souborů, 10 MB na soubor a 50 MB rozbaleno celkem; `__MACOSX/` a skryté
  soubory se přeskočí. Limity hlídají skutečně rozbalené bajty (velikosti v centrálním adresáři lze podvrhnout),
  deklarované velikosti jen odmítnou velký archiv dřív.

## Omezení

Jen faktury neplátce v měně firmy bez DPH a bez odečtu záloh; jednotková cena nejvýše na 2 desetinná místa
a množství na 3. Velikost vstupu omezuje `ImportInputs::MaxFileBytes` (10 MB na soubor), počet souborů 500 a
`post_max_size` (16 MB).
