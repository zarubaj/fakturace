# Legislativní parametry a Daňový přehled

Modul Daňový přehled počítá orientačně daň, pojistné a čistý příjem OSVČ s paušálem 60 %. Zákonné hodnoty jsou **data v repozitáři
verzovaná v čase a podle právní formy**; výpočet pro rok R se vždy ptá „k datu“, nikdy na aktuální hodnotu, takže
zpětné roky dávají stále stejný výsledek.

**Právní forma** (`Company::legalForm`):
výpočet daně a pojistného, profil roku a snapshoty jsou jen pro fyzickou osobu (`individual`). Právnická osoba
(`legal_entity`) má jen fakturované výnosy po měsících, limity DPH a účetní jednotky a informační parametry –
nic se nepočítá (daň a náklady zpracovává účetní).

## Uložení – `config/legislation/cz/<oblast>.neon`

Soubory `wages`, `income_tax`, `credits`, `deductions`, `social`, `health` (fyzická osoba), `vat` (obě formy),
`corporate`, `accounting` (právnická osoba); každý je seznam záznamů:

| Pole | Význam |
| --- | --- |
| `key` | klíč parametru (`social.min_base_main`) |
| `legal_forms` | **povinné** – právní formy, pro které záznam platí: `[individual]`, `[legal_entity]` nebo obě; pro jinou formu se záznam chová, jako by neexistoval. Chybějící nebo neznámá hodnota = výjimka při načtení |
| `value` | číslo (`48967`), sazba jako řetězec (`'0.35'`) nebo struktura (`{rate: '0.60', cap: 1200000}`, `{mode: ceil, step: 1}`) |
| `formula`, `round`, `published` | odvozená hodnota: vzorec nad jinými klíči (`avg_wage * 0.35`), zaokrouhlení `ceil` / `floor` / `half_up` / `none` (2 des. místa) a publikovaná hodnota, kterou výpočet použije |
| `valid_from`, `valid_to` | platnost `'YYYY-MM-DD'` (v uvozovkách); bez `valid_to` platí dál, dokud ji neukončí novější záznam |
| `legal_ref`, `source_url`, `note` | odkaz na zákon (povinný), zdroj, poznámka – zobrazí se v „Parametry roku“ a v rozpisu |
| `id`, `supersedes`, `superseded` | zpětná změna: nový záznam se stejnou platností nese `supersedes: <id původního>`, původní zůstává pro audit se `superseded: true` |

Vzorce smí obsahovat čísla, klíče, `+ - * /` a závorky (`Model\Legislation\FormulaEvaluator`). Záznam bez
`published` se dopočítá ze vzorce (k `valid_from`, závislosti pro první formu záznamu).

`LegislationRepository::get(key, at, LegalForm)` vrací záznam platný k datu pro formu. Integrita
(`LegislationIntegrity`, `LegislationTest`) se kontroluje pro každou dvojici klíč + forma: souvislá platnost bez
mezer a překryvů, vzorec ověřen pro každou formu záznamu. Sady klíčů podle formy jsou v `LegislationSnapshot`:
`IndividualKeys` + `MonthlyKeys` (OSVČ), `EntityKeys` (`corporate.*`, `accounting.*`) a `SharedKeys` (`vat.*`);
nový klíč patří do jedné z nich (a do `ui.tax.parameter_names` – hlídá `TranslationTest`).

Měsíční minima pojistného (`social.min_base_main`, `social.min_base_side`, `health.min_base_main`) se berou
k 1. dni každého měsíce, ostatní parametry k 31. 12. (u probíhajícího roku k datu „stav k“) –
`Model\Legislation\LegislationSnapshot`.

## Jak přidat nový rok

1. Do souborů doplňte záznamy s `valid_from: 'RRRR-01-01'` a u předchozího záznamu stejného klíče nastavte
   `valid_to: '(RRRR-1)-12-31'`. Klíče, které se nemění (sazby, slevy), nechte bez `valid_to` – platí dál.
2. Vstupní veličiny: `vvz` (VVZ roku t−2), `wage_coefficient`, `min_wage`; odvozené (`avg_wage`, `tax_high_threshold`,
   `social.min_base_*`, `social.max_base`, `social.side_threshold`, `health.min_base_main`, `child_bonus_min_income`)
   jako `formula` + `published` z primárního zdroje (ČSSZ, Finanční správa, Sbírka zákonů).
3. `make test` – `LegislationTest` hlídá integritu (souvislá platnost bez mezer a překryvů, odkazy `supersedes`,
   `legal_ref`) a že každý vzorec dává publikovanou hodnotu; `TaxYearCalculatorTest` kontrolní příklady.
4. Doplňte kontrolní příklady nového roku do `tests/Unit/TaxYearCalculatorTest.phpt` a revidujte v merge requestu.
5. Cache parametrů (Nette Cache) se zneplatní změnou souborů sama.

**Zpětná změna** (např. zákon č. 90/2026 Sb. – minimum SP 35 % místo 40 % zpětně od 1. 1. 2026): původnímu
záznamu přidejte `id` a `superseded: true`, nový záznam se stejnou platností dostane `supersedes`. Uzavřené roky
se nepřepočítají samy – uživatel uvidí rozdíl a „Přepočítat podle aktuálních parametrů“.

## Výpočetní strategie

Logika, která se mění jinak než hodnotou, je strategie s vlastní platností a právní formou (`Model\Tax\Rules\*`):
`IncomeTaxRules2024Plus`, `SocialInsuranceRules2024Plus`, `HealthInsuranceRules2024Plus` (`validFromYear()`,
`legalForm()` = `individual`). `TaxCalculationRules` vybere pro formu a rok tu s nejvyšším `validFromYear ≤ rok`;
právnická osoba strategii nemá. Nová legislativa = nová třída
(registrace v `config/services.neon`), stará zůstává pro zpětné roky.

Každý výsledek nese `rulesFingerprint` (SHA-256 použitých záznamů a názvů strategií) a seznam použitých parametrů
s `legal_ref`.

## Výpočet (`Model\Tax\TaxYearCalculator`)

Vše v brick/money (mezivýpočty 2 desetinná místa HALF_UP), zákonné zaokrouhlení jen u základu daně (dolů na stovky),
daně a pojistného (nahoru na Kč) – i to jsou parametry `rounding.*`. Každý krok je řádek rozpisu (`BreakdownLine`:
kód, částka, operandy, klíče parametrů); texty a šablony vzorců jsou v `lang/ui.cs.neon` (`ui.tax.step.*`, `ui.tax.formula.*`).

| Krok | Pravidlo |
| --- | --- |
| příjmy § 7 | `payment.native_amount` plateb k vystaveným fakturám s `paid_on` v roce do data „stav k“ |
| výdaje, zisk | min(příjmy × sazba, strop); zisk ≥ 0 |
| základ | zisk + § 10 (příjem − výdaje ≥ 0) + § 6 hrubý příjem; odpočty (úroky, DPS nad práh + DIP/ŽP do společného limitu) nejvýše do základu; dolů na stovky |
| daň | 15 % / 23 % nad hranicí; sleva na poplatníka do nuly; zvýhodnění na děti, přebytek = bonus při příjmech § 6 + § 7 ≥ 6 × min. mzda; minus zálohy § 6 |
| sociální | Σ měsíčních minim (hlavní / vedlejší); max(55 % zisku, minimum) ≤ max. základ; rok jen s vedlejší činností pod rozhodnou částkou × měsíce/12 = 0 |
| zdravotní | Σ minim za měsíce hlavní činnosti; max(50 % zisku, minimum) |
| čistý příjem | příjmy − daň − sociální − zdravotní |

**Právnická osoba** (`TaxYearService::entityOverview`): `turnover` = fakturované výnosy (vystavené nestornované
faktury podle `COALESCE(taxable_supply_date, issue_date)`, `IncomeSource::revenueByMonth`), `income` = uhrazeno
(platby), limity `LimitEvaluator::evaluateEntity` – `vat_turnover`, `vat_turnover_immediate` (jen neplátce),
`accounting_micro` a od 80 % mikro i `accounting_small` (kritérium `turnover` z `accounting.micro` / `.small`).
`profile`, `result`, `snapshot`, `actualExpenses` jsou `null`; odhad za celý rok přepočte jen hodnotu limitů
(výnosy / m × 12). `save_tax_profile` a `recalculate_tax_year` vrátí `DomainError tax.not_for_legal_form` (409).

**Probíhající rok**: m = číslo měsíce data „stav k“; slevy, zvýhodnění, podmínka bonusu, odpočty a jejich limity
i roční ostatní příjmy × m/12 (HALF_UP na Kč), pojistná minima jen za měsíce 1…m. Stropy paušálu, hranice 23 %,
max. základ SP a limity DPH se nepoměrují. **Odhad za celý rok** (`projection`) = příjmy / m × 12 a m = 12, neukládá se.

**Uzavřený rok**: výsledek se uloží do `tax_year_snapshot` (vstup, výsledek s rozpisem, parametry, otisk) při prvním
zobrazení nebo uložení profilu; další zobrazení čte snapshot. Pokud aktuální výpočet dává jiný otisk nebo čistý
příjem, přehled vrátí `snapshot.outdated` a rozdíl; `recalculate_tax_year` vytvoří nový snapshot (audit `tax_year.recalculated`).

## Aplikační služby a API

| Služba | REST (`/api/v1`) | MCP tool | Scope |
| --- | --- | --- | --- |
| `ListTaxYearsQuery` | `GET /companies/{c}/tax-years` | `list_tax_years` | tax:read |
| `GetTaxOverviewQuery` | `GET /companies/{c}/tax-years/{year}?asOf=&projection=` | `get_tax_overview` | tax:read |
| `SaveTaxYearProfileHandler` | `PUT /companies/{c}/tax-years/{year}/profile` | `save_tax_profile` | tax:write |
| `RecalculateClosedYearHandler` | `POST /companies/{c}/tax-years/{year}/recalculate` | `recalculate_tax_year` | tax:write |
| `GetLegislationParametersQuery` | `GET /legislation/{year}?legalForm=` | `get_legislation_parameters` | tax:read |

`TaxOverviewDto` nese `legalForm` a `revenueByMonth` (výnosy podle data plnění, obě formy);
`get_legislation_parameters` vyžaduje `legalForm` (`individual` / `legal_entity`) a vrací jen parametry a strategie
dané formy (`LegalParameterDto.legalForms`). Rok bez parametrů nevrací chybu: přehled má
`missingParameter {key, date}`, `result` a `limits` jsou prázdné.
Webové UI je `Tax:default` na `/dane[/<rok>]` (firma ze session jako ve zbytku aplikace).

## Mimo rozsah (model je připravený)

Právnická osoba: daň 21 %, náklady a výsledovka, ztráta, dary, zálohy, podíl na zisku, kategorie účetní jednotky
podle aktiv a zaměstnanců (hodnoty jen k informaci v `corporate.*`, `accounting.*`).

Skutečné výdaje a jiné paušály (`ExpenseMethod`), paušální daň, sleva na manžela/ku, ZTP/P, dary, nemocenské,
začínající OSVČ (snížené minimum), zálohy na další rok, sčítání více firem jedné osoby (profil je per firma).
Maximum daňového bonusu zákon od roku 2021 nestanoví – parametr není.
