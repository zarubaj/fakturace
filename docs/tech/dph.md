# DPH – registrace, stav k datu, Registr plátců DPH

Rozhodnutí: [ADR 0009](../adr/0009-registrace-dph-jako-intervaly.md), [ADR 0010](../adr/0010-dph-na-vydanych-dokladech.md).

## Registrace jako intervaly

- Tabulka `company_vat_registration` (entita `Model\Company\VatRegistration`, kolekce `Company::$vatRegistrations`):
  `status` (`payer` / `identified`), `valid_from`, `valid_to` (NULL = trvá, včetně posledního dne), `dic`,
  `tax_period` (`month` / `quarter`, jen plátce), `note`, `created_by_id`. Mezera mezi intervaly = neplátce.
- `Company::vatStatusAt(den): VatStatus` (`None`, `Identified`, `Payer`) je **jediné místo**, které stav určuje;
  `vatRegistrationAt(den)` vrací platný interval (DIČ, období). Dřívější `company.vat_payer`,
  `vat_identified_person`, `vat_payer_since` a `Company::isVatPayer()` jsou zrušené (migrace
  `Version20261108221320` převede zapnuté příznaky na trvající interval).
- Pravidla v entitě (`addVatRegistration`, `updateVatRegistration`, `endVatRegistration`, `removeVatRegistration`):
  intervaly se nepřekrývají (`vat_registration.overlap`), `valid_to ≥ valid_from`, DIČ `CZ` + 8–10 číslic, plátce
  musí mít zdaňovací období. **Nový trvající interval ukončí trvající dřívější interval** dnem před svým začátkem
  (IO → plátce, změna období nebo DIČ k 1. 1.); ohraničený interval uvnitř trvajícího je překryv. `company.dic` se synchronizuje s registrací platnou dnes
  (firma bez DIČ dostane DIČ poslední registrace).
- Souběh: služby zamykají řádek firmy (`CompanyRepository::lock`), protože překryv intervalů DB constraint neumí.

## Rozhodný den dokladu

- Snapshot dodavatele (`Document::refreshSupplierSnapshot`) bere stav a DIČ z registrace platné k
  `Document::vatDecisiveDate()` = DUZP, bez DUZP (výzva k úhradě, koncept) datum vystavení: `supplier_vat_payer`
  a `supplier_dic` = DIČ registrace. Při vystavení se nejdřív určí DUZP, pak snapshot.
- Faktura z výzvy (`IssueInvoiceFromProformaHandler::taxableSupplyDate`): kandidát DUZP = den úhrady (konec období,
  datum vystavení); DUZP se nastaví, je-li firma plátcem k tomuto dni **nebo** k datu vystavení – úplata přijatá
  ještě jako neplátce s fakturou vystavenou v plátcovství tak dostane DUZP = den úhrady a je dokladem neplátce.
- Pravidelná faktura: DUZP = konec období, je-li firma k němu plátcem.
- Daňový přehled bere plátcovství i limity podle stavu k datu přehledu (`TaxYearService`, `LimitEvaluator`).

## Kolize s vystavenými doklady

`Application\Vat\VatRegistrationGuard` po každé změně intervalů (v transakci, před flush) projde vystavené faktury
a opravné doklady firmy (`DocumentRepository::issuedVatSnapshots` – i stornované, bez smazaných, rozhodný den
`COALESCE(taxable_supply_date, issue_date)`) a porovná `supplier_vat_payer` se stavem k rozhodnému dni. Rozdíl =
`ValidationFailed` `vat_registration.conflicts_documents` (počet, prvních 10 čísel) a nic se neuloží – doklad
s chybným režimem je daňové riziko, proto žádné „uložit s varováním“. Smazání intervalu jde jen bez vystavených
dokladů v jeho období (`vat_registration.has_documents`); jinak se registrace ukončí.

## Služby, API a MCP

| Operace | REST | Služba | Scope |
| --- | --- | --- | --- |
| `list_vat_registrations` | GET `/companies/{c}/vat-registrations` | `ListVatRegistrationsQuery` → `VatRegistrationsDto` (stav dnes + intervaly) | settings:read |
| `get_vat_status` | GET `/companies/{c}/vat-status?date=` | `GetVatStatusQuery` → `VatStatusDto` (stav, DIČ, období, nejbližší změna) | settings:read |
| `create_vat_registration` / `update_vat_registration` | POST / PUT `/companies/{c}/vat-registrations[/{id}]` | `SaveVatRegistrationHandler` | settings:write |
| `end_vat_registration` | POST `…/vat-registrations/{id}/end` (`validTo`, prázdné = znovu trvá) | `EndVatRegistrationHandler` | settings:write |
| `delete_vat_registration` | DELETE `…/vat-registrations/{id}` | `DeleteVatRegistrationHandler` | settings:write |
| `lookup_vat_payer` | GET `/registry/vat-payers?dic=` | `LookupVatPayerQuery` → `VatSubjectDto` | settings:read nebo contacts:read |

`update_company_settings` pole `vatPayer` / `vatIdentifiedPerson` nezná (422), `CompanyDto` je nevrací.
Audit na firmě: `vat_registration.created`, `.updated`, `.ended` (i automatické ukončení), `.deleted` se stavem,
daty, DIČ a obdobím. Web: Nastavení → Firma, sekce DPH (`SettingsPresenter::actionVatRegistration`,
`vatRegistration.latte`, ukončení `?end=1`).

## Registr plátců DPH

- Rozhraní `Application\Registry\VatPayerRegistry::findByDic()`, implementace
  `Infrastructure\Registry\FinancniSpravaVatPayerRegistry`: SOAP služba Finanční správy `rozhraniCRPDPH`
  (`https://adisrws.mfcr.cz/dpr/axis2/services/rozhraniCRPDPH.rozhraniCRPDPHSOAP`, WSDL `?wsdl`), operace
  **`getStatusNespolehlivySubjektRozsirenyV2`** (DIČ bez `CZ`). Pevná adresa, ne zadaná uživatelem – proto bez
  `OutboundGuard`; timeout 5 s, cache 24 h; odstávka (`statusCode ≠ 0`, denně 0:00–0:10) a chyby =
  `vat_registry.unavailable` a necachují se.
- `VatSubjectXmlMapper`: `typSubjektu` `PLATCE_DPH` / `IDENTIFIKOVANA_OSOBA` / `SKUPINA_DPH` / `NESPOLEHLIVA_OSOBA` /
  `NENALEZEN` → `payer` / `identified` / `group` / `unreliable_person` / `not_found`, `nespolehlivyPlatce = ANO`,
  datum zveřejnění nespolehlivosti, číslo FÚ, název, zveřejněné účty (`predcisli-cislo/kodBanky` nebo IBAN, bez účtů
  s `datumZverejneniUkonceni`). **Datum registrace služba nevrací** – zadává se ručně podle rozhodnutí FÚ.
- Použití: `SaveVatRegistrationHandler` ověří DIČ registrace platné dnes a vrátí `registryCheck`
  (`confirmed`, `not_found` – nový plátce se v registru objeví se zpožděním, `different_type`, `unavailable`).
  Jen informace (flash v UI), nikdy blokace.
- Testy a E2E: `tests/Toolkit/FixtureVatPayerRegistry` s odpověďmi v `tests/Fixtures/vat-registry/<číslice>.xml`
  (`00006947` je skutečná odpověď služby, ostatní vymyšlené ve stejném tvaru: `12345679` plátce s účty,
  `99999990` nespolehlivý plátce, `8001011234` identifikovaná osoba; `CZ11111119` = registr nedostupný).

## Sazby a parametry DPH v čase

- `config/legislation/cz/vat.neon` (formát viz [legislativa.md](legislativa.md)): `vat.rate.standard` 21 (od 2013),
  `vat.rate.reduced_first` 15 (2013–2023), `vat.rate.reduced_second` 10 (2015–2023), `vat.rate.reduced` 12
  (od 2024), `vat.rate.zero` 0 (osvobozená plnění – není zákonná sazba); `vat.invoice_deadline_days` 15,
  `vat.quarterly_turnover_limit` (10 mil. do 2024, 15 mil. od 2025), `vat.kh_item_threshold` 10 000,
  `vat.identified_goods_limit` 326 000. Limity a lhůty jsou v `LegislationSnapshot::SharedKeys` (Parametry roku
  v Daňovém přehledu); sazby ne – končí v čase a snapshot roku je nepotřebuje.
- `Model\Legislation\VatRates`: `at(den)` sazby platné k datu (od nejvyšší), `isValidAt(sazba, den)`, `all()`
  celá historie, `parameter(klíč, den)`. Doklad smí mít jen sazbu platnou k DUZP – přijaté doklady to kontrolují
  v `ReceivedDocumentMapper` (`vat.rate_invalid_at_date` u `items.N.vatRate`); vstup `vatRate` je číslo nebo `none`.
- `list_vat_rates` (GET `/legislation/vat-rates?date=&all=`, `ListVatRatesQuery`, scope tax/invoices/expenses:read);
  `ListVatRatesQuery::options()` = volby selectu (platné dnes, pak historické „(do 31. 12. 2023)“).
- Nová sazba = nový záznam s `valid_from` a `valid_to` u starého (integrita hlídá `LegislationTest`).

## Vydané doklady s DPH

- **Režim** (`VatMode`: `none`, `with_vat`, `reverse_charge`, `eu_reverse_charge`, `outside_scope`, `exempt`) určuje
  `Document::resolveVat()` při každém přepočtu vydaného dokladu podle stavu firmy k `vatDecisiveDate()` (DUZP, u výzvy
  datum vystavení): zadaný režim, pokud ho stav dovolí (`VatMode::allowedFor` – neplátce jen `none`, identifikovaná
  osoba `none` / `eu_reverse_charge` / `outside_scope`), jinak výchozí (`VatMode::defaultFor` – plátce `with_vat`,
  odběratel z EU s DIČ `eu_reverse_charge`, mimo EU `outside_scope`). Vstup `vatMode` prázdný = výchozí.
- **Sazby položek** jen u `with_vat`; nezadaná sazba (`ItemData::$defaultVatRate`, nepersistováno) = základní sazba
  k DUZP (`VatRates`), `none` = položka mimo DPH. Mapper odmítne sazbu neplatnou k DUZP (`vat.rate_invalid_at_date`).
  Výzva neplátce → faktura plátce (úhrada po registraci): položky bez sazby dostanou základní sazbu.
- **DUZP** je vstup (`taxableSupplyDate`), výchozí datum vystavení, u plátce s obdobím plnění konec období, nejpozději
  datum vystavení (`Document::defaultTaxableSupplyDate`); `issue()` ho přepíše jen předaným DUZP (faktura z výzvy).
  DUZP po datu vystavení = `invoice.issue.supply_after_issue`. Pravidelné faktury DUZP nepředávají (výchozí pravidla).
- **Výpočet**: `DocumentCalculator::calculate(…, withVat, pricesIncludeVat, exchangeRate)` – `VatStrategy` / `NoVat`
  zrušené. U cizí měny souhrn po sazbách i v Kč (`document_vat_summary.base_native`, `vat_native`) a
  `document.vat_total_native` (HALF_UP z částek v měně, kurz dokladu – výchozí kurz ČNB k DUZP).
- **Náležitosti** (`assertVatContentValid`, jen faktury, ne výzvy): DIČ dodavatele u režimů kromě `none` /
  `outside_scope`, DIČ odběratele u přenesení (`reverse_charge` CZ, `eu_reverse_charge` jiný stát), důvod u `exempt`.
- **Snapshot**: `document.supplier_vat_status` (`none` / `identified` / `payer`) k DUZP; `supplier_vat_payer` zůstává.
  Úprava vystaveného neodeslaného dokladu snapshot DPH a DIČ obnoví (DUZP se mohlo změnit). `canonicalData()` přidá
  `supplierVatStatus`, `vatSummary` a `vatTotalNative` jen u vydaných dokladů a jen když nejsou výchozí – hashe
  starších dokladů zůstávají platné.
- **API**: `InvoiceInput` + `taxableSupplyDate`, `vatMode`, `exemptionReason`, `items[].vatRate`; `InvoiceDto` +
  `vatSummary` (s Kč), `vatTotalNative`, `exemptionReason`, `supplier.vatStatus`, `identificationRequired`. Filtr
  seznamu `vatMode` (`list_invoices?vatMode=…`, v UI select „Režim DPH“ jen firmě s registrací).
- **Náhled součtů** `preview_invoice_totals` (POST `/companies/{c}/invoices/preview`, `PreviewInvoiceTotalsQuery`,
  `invoices:read`): stejný vstup, mapper, validace a výpočet jako koncept – doklad se sestaví jen v paměti (bez
  persistence, auditu a čísla) a vrátí `InvoiceTotalsDto` (stav k DUZP, režim, součty, položky, rekapitulace, Kč).
- **Editor**: pole DUZP, text „K datu plnění …: Plátce DPH“, blok DPH (režim, důvod osvobození) a sloupec sazby –
  řídí je `invoiceEditor.ts` podle intervalů registrace (`vatStatusAt` v JS, stejné pravidlo jako
  `Company::vatStatusAt`). Součet se nejdřív spočítá v prohlížeči a 300 ms po poslední změně ho nahradí výpočet
  serveru: formulář s `data-preview` pošle svá data s tlačítkem `preview` (bez validace, `onClick` → JSON
  z `PreviewInvoiceTotalsQuery`), editor ukáže celkem, základ a DPH a součty řádků; chyba vstupu = zůstane orientační
  součet. Detail: DUZP, režim, rekapitulace.
- **Povinnost registrace IO**: `VatMode::requiresIdentification` – neplátce k DUZP fakturuje odběrateli z jiného
  státu EU s DIČ → `InvoiceDto::identificationRequired` a upozornění v detailu s odkazem do Nastavení → Firma → DPH
  (neblokuje; přijatá služba ze zahraničí má obdobné upozornění v detailu výdaje).

## Výzvy, pravidelné doklady, import ISDOC

- **Výzva k úhradě** plátce (stav k datu vystavení výzvy) má režim a sazby jako faktura – částka k úhradě je s DPH,
  PDF ji označí jako informativní. Faktura z výzvy převezme sazby a režim (pokud ho stav k DUZP dovolí); výzva
  neplátce → faktura plátce dostane u položek základní sazbu. Lhůta 15 dnů se počítá od úhrady jen když je firma
  k datu úhrady plátcem; koncept faktury plátce ukazuje lhůtu od DUZP (`ui.vat.deadline`, od 12. dne červeně).
- **Pravidelné doklady**: `recurring_document.vat_mode` (NULL = výchozí podle stavu) a
  `recurring_document_item.vat_rate` VARCHAR(4) („21“, „none“ = mimo DPH, NULL = základní sazba) – řetězec místo
  DECIMAL, aby šlo rozlišit „mimo DPH“ a „základní“. Použijí se jen, je-li firma k DUZP plátcem; DUZP podle výchozích
  pravidel (konec období, nejpozději datum vystavení). Formulář šablony je ukazuje jen firmě s registrací.
- **Import ISDOC** (`ImportDocumentsHandler`): rozhodný den = `TaxPointDate`, jinak datum vystavení. Doklad s DPH
  (`VATApplicable` nebo nenulová daň) jen u plátce k tomuto dni, doklad bez DPH jen mimo plátcovství – jinak
  `import.document.vat_status_mismatch` (už v náhledu); sazby řádků musí platit k DUZP (`vat_rate_invalid`), součet
  s DPH musí sedět na `PayableAmount`. Stránka migrace upozorní, že registrace se zadává před importem.

## Přijaté doklady a kontakty

- **Odpočet** (`vat_deductible`) jen když je firma plátcem k DUZP přijatého plnění – jinak ho `updateReceived` vypne
  (neplátce i identifikovaná osoba nárok nemají). Editor ukáže text podle stavu dnes, detail podle stavu k DUZP.
- **Samovyměření** (`reverse_charge` u přijatého dokladu): položky se sazbou, `vat_total` = daň k přiznání, `total`
  (k úhradě, platby, deník) = jen základ. Neplátce se samovyměřením → upozornění na povinnost registrace IO.
- **Kontakt**: `contact.vat_payer` (NULL = neznámo; ARES předvyplní, ručně ano / ne), `vat_unreliable`,
  `vat_checked_at`. `ContactVatCheck` ověří české DIČ v Registru plátců DPH při každém uložení a akcí
  `check_contact_vat` (POST `/contacts/{id}/vat-check`, tlačítko v editaci kontaktu); nedostupný registr uložení
  neblokuje. Audit `vat_registry.checked` jen při nálezu nespolehlivého plátce.
- **Ručení** (`CheckReceivedSupplierQuery`, GET `…/received-documents/{id}/supplier-check`, detail přijatého dokladu):
  jen u plátce k DUZP a dodavatele s českým DIČ – `unreliable`, `account_not_published` (účet dokladu není mezi
  zveřejněnými, porovnání bez úvodních nul a s IBAN), `not_payer`. Jen informace.

## Opravný daňový doklad

- `DocumentType::Correction`, `IssuedDocumentKind::Correction` (stejné služby jako faktury – seznam, detail, úprava,
  vystavení, platby, PDF, e-mail), výchozí řada **OD** `{YY}41{NNNNNN}` (`NumberSeries::defaultCorrectionSeries`,
  migrace pro stávající firmy), URL `/opravne-doklady`, REST `/companies/{c}/corrections`, menu jen firmě s registrací
  plátce.
- Vzniká jen k vystavené faktuře s DPH (`Document::linkCorrection`, `correction.original_invalid`) přes
  `CreateCorrectionDraftHandler` (`create_correction_document`, POST `/invoices/{id}/corrections`, akce v detailu
  faktury): koncept = celá faktura se **zápornými cenami** (množství kladná), stejná měna, kurz, režim a sazby,
  DUZP = den opravy, povinný důvod (`document.correction_reason`). Částečná oprava = úprava položek.
- Vystavení (`assertCorrectionValid`): součet záporný (`correction.total_not_negative` – zvýšení řeší nová faktura),
  nejvýš do výše faktury (`correction.exceeds_original`), důvod. Hash obsahuje důvod a číslo původní faktury.
- Vazba jednosměrně ODD → faktura (`related_document_id`); faktura ukazuje seznam oprav (`InvoiceDto::corrections`,
  `DocumentRepository::listCorrections`).
- Storno odeslané (zamčené) faktury s DPH je zakázané (`invoice.cancel.use_correction`), UI místo něj nabídne opravu.
- Vrácení peněz = platba ODD zadaná kladně, uložená záporně (`Payment` u typu correction vyžaduje zápornou částku,
  `PaymentStatus` a `remainingAmount` počítají s absolutní hodnotou – `remainingAmount` ODD je kladná nevrácená část).
  QR platba se u ODD netiskne.
- **Párování z banky**: odchozí pohyb se k ODD přiřadí jako vrácení (`BankTransaction::assertAssignable(…, refund)`,
  příchozí → `bank.assign.incoming_refund`; přiřazená částka pohybu se sčítá v absolutní hodnotě). Automaticky
  (`PaymentMatcher::autoMatch`, pravidlo 4): odchozí pohyb s VS ODD a částkou = nevrácená část; kandidáti ručního
  přiřazení odchozího pohybu obsahují i otevřené ODD (štítek „opravný doklad“). `DocumentRepository::listOpen` bez
  typu opravné doklady vynechává (příchozí platby je nehradí), `type: Correction` vrací jen je.
- **Zápočet** (`OffsetCorrectionHandler`, `offset_correction_document` POST `/corrections/{id}/offsets`,
  kandidáti `list_correction_offset_candidates`, dialog „Započíst“ v detailu ODD): nevrácená část se započte proti
  vystavené faktuře s nedoplatkem téhož odběratele (shodné IČO, jinak kontakt, jinak jméno) a měny, i opravované –
  dvě platby bez účtu s poznámkou („Zápočet s fakturou …“ záporně na ODD, „Zápočet s opravným dokladem …“ na faktuře),
  audit `payment.offset`. Částka výchozí = menší z nevrácené části a nedoplatku. Zrušení = smazání obou plateb.
- ODD je účetní doklad: obrat a příjmy (přes zápornou platbu) se sníží; zápočet se v příjmech vyruší. PDF v2: titulek
  „Opravný daňový doklad“, odkaz na fakturu a důvod. E-mail vlastní šablonou `correction_issued` (jediná povolená
  k vystavenému ODD, stornovanému `invoice_cancelled`) se symboly `correction.original_number`, `correction.reason`,
  `invoice.taxable_supply_date`.

## Reporty

- `AccountingDocuments::taxBaseRatio()` – podíl úhrady, který je příjmem / výdajem daňové evidence: vydaný doklad
  `with_vat` základ / celkem, přijatý s nárokem na odpočet bez odpočitatelné daně (poměrný odpočet jen jeho část,
  samovyměření má total = základ), jinak 1. Používá ho `DbalIncomeSource::paymentsByMonth` (příjmy § 7 v Daňovém
  přehledu) i `DbalFinanceReadModel::payments` (peněžní deník, statistika příjmů a výdajů).
- Obrat pro DPH (`revenueByMonth`, § 4a) = základ (`subtotal`) v Kč kurzem dokladu podle DUZP – i zpětně; u dokladů
  neplátce je stejný jako dřív, u plátce nižší (limity se dosáhnou později).
- `LimitEvaluator` dostává `VatStatus` k datu přehledu: neplátce a IO limity registrace, plátce limit
  `vat.quarterly_turnover_limit` (čtvrtletní zdaňovací období).

## Přehled DPH (Finance → DPH)

- `GetVatSummaryQuery` (`get_vat_summary`, GET `/companies/{c}/vat-summary?period=2027-03|2027-Q1`, scope
  `tax:read`, stránka `/dph` – menu jen firmě s registrací): výchozí období podle `tax_period` registrace k dnešku.
  Jen podklad, žádný export.
- `VatSummarySource` / `DbalVatSummarySource`: vydané účetní doklady (faktury i opravné doklady, ne storna) podle
  DUZP – výstup po sazbách z `document_vat_summary` (v Kč `*_native`), základy režimů `eu_reverse_charge` (ř. 21,
  souhrnné hlášení kód 3 po DIČ odběratele), `reverse_charge` (ř. 25), `outside_scope` (ř. 26), `exempt` (ř. 50);
  přijaté doklady podle `vat_deduction_period` – samovyměření (výstup) a odpočet po poměru.
- Kontrolní hlášení: vydané s DIČ odběratele a celkem vč. DPH nad `vat.kh_item_threshold` jednotlivě (A.4), ostatní
  po sazbách (A.5); přijaté s nárokem obdobně B.2 / B.3 (samovyměření do B.2 / B.3 nejde).

## PDF v2 a e-maily

- Šablona v2 (`app/Presentation/Pdf/v2/`), od v3 (moderní vzhled) obsah beze změny; vystavené doklady si nesou
  svou verzi, `pdf:regenerate` starší doklady kreslí dál šablonou v1 / v2. Rozhoduje snapshot: `supplier.vatStatus` a `vatMode`.
- Plátce: titulek „Faktura – daňový doklad“, DIČ dodavatele, DUZP, u `with_vat` sloupce *Základ*, *Sazba*, *DPH*,
  *Celkem s DPH*, rekapitulace po sazbách, „Celkem bez DPH“ / „DPH celkem“; cizí měna i rekapitulace v Kč
  s kurzem a dnem. Texty režimů: „Daň odvede zákazník.“ (+ „VAT reverse charge.“ u EU), „Plnění není předmětem daně
  v tuzemsku.“, „Osvobozeno od daně – důvod“.
- Neplátce a identifikovaná osoba v tuzemsku: jako v1 („Neplátce DPH“, bez DIČ dodavatele a DUZP); IO u plnění do EU
  DIČ a text „daň odvede zákazník“. Výzva plátce: informativní rekapitulace a věta, že DPH bude na daňovém dokladu.
- E-maily: nové zástupné symboly `{{invoice.subtotal}}` (bez DPH) a `{{invoice.vat_total}}`; `{{document.type_label}}`
  a `{{proforma.after_payment}}` podle snapshotu plátcovství.

## Testy

`tests/Unit/VatRegistrationTest.phpt` (intervaly, hrany dnů, překryvy, IO → plátce, validace),
`tests/Unit/VatPayerRegistryTest.phpt` (mapování SOAP, cache, chyby), `tests/Integration/VatRegistrationTest.phpt`
(služby, snapshot k DUZP, kolize, výzva před/po registraci, audit, REST, MCP, izolace),
`tests/Integration/VatInvoiceTest.phpt` (režimy, sazby, DUZP, Kč, náležitosti, IO, upozornění na registraci IO,
náhled součtů, filtr režimu, úprava přes hranici, REST), `tests/Integration/CorrectionTest.phpt` (ODD, vrácení ručně
i z banky, zápočet, e-mail), `tests/e2e/specs/vat.spec.ts` (Nastavení → Firma → DPH, faktura plátce v editoru se
součtem ze serveru, filtr, opravný doklad se zápočtem, upozornění IO).
