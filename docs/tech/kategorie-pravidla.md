# Kategorie příjmů a výdajů, ostatní platby a pravidla plateb

## Model

`App\Model\Finance\FinanceCategory` → tabulka `finance_category` (per firma):

| Sloupec | Význam |
| --- | --- |
| `code` | stabilní kód systémové kategorie (`services_sale`, `insurance_social`…), u vlastních `NULL`; unikát `(company_id, code)` |
| `name` | název; cesta pro zobrazení `Skupina › Kategorie` (`getPath()`) |
| `parent_id` | skupina (jen jedna úroveň) |
| `is_group` | skupina – nejde přiřadit; po založení nejde změnit na kategorii a naopak |
| `direction` | `income` / `expense` / `both` (`CategoryDirection::allows()` pro filtr výběru) |
| `tax_treatment` | `taxable` / `non_taxable` / `personal` / `transfer` (`TaxTreatment`) |
| `color`, `sort_order`, `active` | zobrazení, pořadí, deaktivace |

- Kategorie ve skupině **dědí** `direction` a `tax_treatment` (entita je při `update()` převezme ze skupiny,
  `SaveCategoryHandler` po změně skupiny volá `inheritFromParent()` u podkategorií). Hodnoty jsou uložené
  i u podkategorie, dotazy statistik tak nepotřebují join na skupinu.
- `isAssignable()` = není skupina, je aktivní a aktivní je i její skupina.
- Výchozí sada `FinanceCategoryDefaults::Set` (plochá, 18 kategorií) se zakládá v `CompanyDefaults::create()`;
  stávajícím firmám ji doplnila migrace `Version20261108125813` (spolu se scopes `expenses:read/write`). Daň z příjmů
  a pojistné jsou `both` kvůli vratkám (stávajícím firmám `Version20261224210000`).
- Smazat jde jen vlastní kategorii bez odkazů (`FinanceCategoryRepository::countUsages()` – seznam tabulek
  a sloupců v `DoctrineFinanceCategoryRepository::UsageColumns`, doplňuje se s každou tabulkou, která na kategorii odkazuje).

## Kategorie na dokladu

- `document.category_id` (hlavička) a `document_item.category_id` (položka, `NULL` = podle hlavičky). Statistiky
  berou kategorii položky, jinak hlavičky.
- Vydaná faktura: `InvoiceInputs::invoice()` + `categoryId` hlavičky a položek; bez `categoryId` se použije
  `company.default_income_category_id` (nastavuje `SaveCategoryDefaultsHandler`, nová firma = *Prodej služeb*).
  Kategorie musí být přiřaditelná a směr musí dovolit příjem (`Document::checkCategory`); neaktivní kategorie,
  která už na dokladu je, smí zůstat.
- Kategorie je **interní členění** – není v `canonicalData()` (hash, PDF) a jde měnit i na zamčeném a stornovaném
  dokladu: `UpdateCategoriesHandler` → `Document::changeCategories()`. `category` je v `Document::MutableAfterLock`,
  `DocumentImmutabilityListener` pustí update položky měnící jen `category`, a trigger `document_item_before_update`
  (migrace `Version20261108130616`) blokuje na zamčeném dokladu jen změnu jiných sloupců než `category_id`/`updated_at`.
- Import ISDOC zakládá doklady s výchozí kategorií firmy.

## Ostatní platby (pohyb bez dokladu)

`bank_transaction.category_id`, `note`, `payment_rule_id` (pravidlo, které zařadilo), `counterpart_transaction_id`
(protipohyb převodu). `BankTransaction::categorize()` – jen pohyb bez přiřazených dokladů, kategorie přiřaditelná
a se směrem pohybu; stav `categorized` (zrušení → `unmatched`). Kategorie s režimem `transfer`:
`PaymentRuleService::linkTransfer()` najde protipohyb (`BankTransactionRepository::findTransferCounterpart` – opačná
částka, jiný účet firmy, ±2 dny, bez dokladů) a zařadí ho stejně; zrušení zařazení ruší i protipohyb.

## Pravidla plateb

`App\Model\Payment\PaymentRule` → `payment_rule`: `priority`, `direction` (`in`/`out`/`any`), `bank_account_id`,
`counterparty_account` (`*` = libovolné znaky; porovnává se normalizované číslo bez úvodních nul i původní text),
`counterparty_bank_code`, VS/SS/KS (bez úvodních nul), `message_contains` (zpráva + název protistrany, bez diakritiky
a velikosti písmen), `amount_from`/`amount_to` (absolutní částka), `category_id`, `note`, `active`, statistika
`applied_count`, `last_applied_at`. Pravidlo bez podmínky nejde uložit,
stejně jako pravidlo se směrem, který kategorie nedovolí (`payment_rule.direction_mismatch`); u `any` s jednosměrnou
kategorií UI jen upozorní.

`PaymentRuleService::apply()` – pro pohyby ve stavu `unmatched` bez dokladů první vyhovující aktivní pravidlo podle
priority. Když kategorii nejde přiřadit (směr, neaktivní), zkusí další pravidlo; nezařadí-li pohyb žádné, započte ho do
`skippedCount` / `skippedRules` (`PaymentRuleResultDto`, `ImportResultDto`). Volá ho `ImportBankStatementHandler` po automatickém párování
(i u účtů bez párování; `ImportResultDto::$categorizedCount`) a `apply_payment_rules`.

Návrhy pravidel v UI (`SettingsPresenter::RuleTemplates`): FÚ 721-*/0710 → daň z příjmů, 705-*/0710 → DPH,
OSSZ (0710) → sociální pojištění, zdravotní pojištění, „bankomat“ → osobní výběr, vlastní účty → převod.

## Služby a API

| Služba | REST | MCP | Scope |
| --- | --- | --- | --- |
| `ListCategoriesQuery` (`handle`, `get`) | `GET /companies/{c}/categories?direction&onlyActive`, `GET …/{id}` | `list_categories` | expenses:read / invoices:read / settings:read |
| `SaveCategoryHandler` | `POST …/categories`, `PUT …/{id}` | `create_category`, `update_category` | settings:write / expenses:write |
| `DeleteCategoryHandler` | `DELETE …/{id}` | – | settings:write / expenses:write |
| `SaveCategoryDefaultsHandler` | `PUT …/categories/defaults` | – | settings:write / expenses:write |
| `UpdateCategoriesHandler` | `PUT …/invoices/{id}/categories` | `update_invoice_categories` | invoices:write |
| `CategorizeBankTransactionHandler` | `PUT …/bank-transactions/{id}/category` (`categoryId`, `note`) | `categorize_bank_transaction` | bank:write |
| `PaymentRulesHandler` (`list`, `get`, `save`, `delete`, `apply`) | `GET/POST …/payment-rules`, `GET/PUT/DELETE …/{id}`, `POST …/payment-rules/apply` | `list_payment_rules`, `create_payment_rule`, `update_payment_rule`, `apply_payment_rules` | bank:read / bank:write |

Seznam je strom: kořeny podle `sort_order`, pod skupinou její kategorie. `TenantContext::requireAnyScope()` stačí
jeden z uvedených scopes (kategorie čte i editor faktur s `invoices:read`).

## UI

Nastavení → Kategorie (`SettingsPresenter::renderCategories`, `actionCategory?group=1|parentId=`). Výběr kategorie
ve formulářích skládá `Presentation\UI\CategoryOptions::build()` – samostatné kategorie nahoře, ostatní v `<optgroup>`
podle skupiny; select se vytváří se `setTranslator(null)` (názvy jsou data, ne klíče překladu).
