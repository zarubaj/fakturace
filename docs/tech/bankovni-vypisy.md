# Bankovní výpisy a párování plateb

Import výpisů, bankovní pohyby (`bank_transaction`) a párování s fakturami (`payment.bank_transaction_id`).
Uživatelský popis: [docs/user/banka.md](../user/banka.md).

## Tok importu

```
soubor (base64) → ImportBankStatementHandler
  → BankStatementReader (registr StatementParser: výběr podle formátu nebo detect())
  → list<ParsedStatement> (Model\Bank – nezávislé na formátu)
  → účet: zvolený bankAccountId (musí sedět s číslem ve výpisu) nebo dohledání podle čísla účtu
  → bank_statement_import (dávka) + nové bank_transaction (deduplikace external_id v rámci účtu)
  → pairing_enabled ? PaymentMatcher::autoMatch() pro každý nový pohyb
```

- Jedna DB transakce na celý soubor – chyba (účet, měna, parser) neuloží nic.
- Soubor může obsahovat víc výpisů (víc hlaviček); každý je samostatný import, účet se ověřuje u každého.
- Chyby parseru (`StatementParseError`, kód `bank.parse.*` s číslem řádku) se vrací jako chyba pole `content` (422).
- `raw_data` pohybu uchovává původní pole záznamu + kód formátu (pro ladění a budoucí přepárování).

## Přidání formátu

Formát = jedna třída implementující `App\Model\Bank\StatementParser`:

```php
interface StatementParser
{
	public function format(): string;                              // stabilní kód: 'abo', 'csv-mbank', 'camt053'…
	public function detect(string $content, string $filename): bool; // levná kontrola obsahu pro autodetekci
	public function parse(string $content): array;                   // non-empty-list<ParsedStatement>
}
```

1. Implementace do `app/Infrastructure/BankStatement/` (čisté PHP, žádný stav), vrací `ParsedStatement`
   a `ParsedTransaction` – částka se znaménkem v jednotkách měny (`BigDecimal`), `externalId` stabilní
   napříč exporty (ID pohybu z banky; když chybí, otisk řádku), protiúčet jako `AccountNumber`.
2. Registrace v `config/services.neon` (sekce *bankovní výpisy*) – `BankStatementReader` dostane všechny
   služby typu `StatementParser` (`typed()`); pořadí určuje prioritu autodetekce.
3. Překlad názvu formátu `ui.bank.format.<kód>` a chybových kódů `errors.bank.parse.*`.
4. Unit test s vymyšlenou fixture v `tests/Fixtures/bank/` (žádná reálná data z výpisů).

Kód formátu se automaticky objeví ve výběru formátu v UI, v `enum` vstupu `import_bank_statement` (REST/MCP)
i v hlášce „podporované formáty“. Pozor: deduplikace je podle `external_id` – dva formáty téže banky by měly
dávat stejné ID pohybu, jinak by se pohyb importovaný v jiném formátu uložil podruhé.

## Formát ABO / GPC (`AboStatementParser`)

Pevná délka řádku 128 znaků, Windows-1250 (UTF-8 vstup se nejdřív převede, pozice polí jsou v bajtech).

| Záznam | Pozice (od 0) | Pole |
| --- | --- | --- |
| `074` hlavička | 3–18 | účet (6 předčíslí + 10 číslo) |
| | 19–38 | název účtu |
| | 39–44 | datum starého zůstatku DDMMRR (= začátek období) |
| | 45–58, 59 | starý zůstatek v haléřích, znaménko |
| | 60–73, 74 | nový zůstatek, znaménko |
| | 75–89, 90–104 | obraty debet / kredit (se znaménkem) |
| | 105–107 | číslo výpisu |
| | 108–113 | datum výpisu (= konec období) |
| `075` pohyb | 19–34 | protiúčet (6 + 10) |
| | 35–47 | ID pohybu → `external_id` |
| | 48–59 | částka v haléřích |
| | 60 | kód účtování: 1 debet (−), 2 kredit (+), 4 storno debetu (+), 5 storno kreditu (−) |
| | 61–70 | VS |
| | 71–80 | `00` + kód banky protiúčtu (4) + KS (4) |
| | 81–90 | SS |
| | 91–96 | datum valuty |
| | 97–116 | název (mBank: typ transakce, např. „PŘÍCHOZÍ PLATBA Z JI“) |
| | 118–121 | kód měny ISO 4217 číselně (mBank: vlastní kód typu transakce → měna = měna účtu) |
| | 122–127 | datum zaúčtování → `booked_on` (jinak datum valuty) |
| `078`/`079` | 3– | zpráva pro příjemce, připojí se k předchozímu pohybu |

VS a SS se ukládají bez úvodních nul, KS ve čtyřmístném tvaru; samé nuly = prázdné.

## Párování (`PaymentMatcher`)

- **Směr**: příchozí pohyb hradí vydané doklady, odchozí přijaté (`DocumentDirection`, `BankTransaction::assertAssignable`).
  Částky pohybu se při párování berou kladně (`unassignedAmount()` = |částka| − přiřazeno).
- **Automaticky** (při importu u účtu s `pairing_enabled`, nebo akcí `match_bank_transactions`), jen pohyb ve stavu
  `unmatched`, právě jeden kandidát (více shod = nic):
  1. VS pohybu = VS dokladu (`TRIM(LEADING '0')`), měna účtu = měna dokladu a nedoplatek = nepřiřazená částka přesně;
  2. doklad v cizí měně, pohyb v CZK: shodný VS a částka v toleranci ±5 % od nedoplatku × kurz ČNB ke dni
     zaúčtování (`listOpenByVariableSymbol`) – doklad se uhradí celý, CZK = částka pohybu;
  3. odchozí pohyb bez VS, `company.bank_card_auto_match`: přijatý doklad se způsobem úhrady **kartou**, přesná částka,
     datum vystavení ±1 den od zaúčtování.

  Výsledek → `Document::recordPayment(…, $bankTransaction)` s datem zaúčtování a účtem pohybu; protiúčet se uloží
  ke kontaktu dokladu (`Contact::learnBankAccount`).
- **Ručně** (`assign_bank_transaction`): libovolná otevřená faktura, částka nejvýše nepřiřazená část pohybu
  (výchozí = zbytek pohybu, nejvýše nedoplatek faktury); přeplatek faktury je povolen jako u ruční platby.
  Kandidáti v detailu jsou řazeni podle shody VS, částky (u cizí měny v toleranci) a protiúčtu mezi účty kontaktu
  dokladu (`MatchCandidateDto::$accountMatch`). `documentAmount` = uhrazená část dokladu v cizí měně z CZK pohybu.
- **Přijatý doklad z pohybu** (`create_received_from_transaction`, `CreateReceivedFromTransactionHandler`): předvyplní
  dodavatele podle protiúčtu (kontakt s tímto účtem, jinak název z výpisu), datum, VS, měnu a částku (položka mimo DPH),
  typ (bez protiúčtu = účtenka kartou), doklad zaeviduje a spáruje s pohybem.
- **Zrušení** (`unassign_bank_transaction`): `Document::removePayment($payment, unlinkTransaction: true)`;
  `delete_payment` platbu z pohybu odmítne (`payment.linked_to_transaction`).
- `bank_transaction.match_status` (`unmatched`, `partial`, `matched`, `ignored`, `categorized`) přepočítává entita
  při každé změně plateb – kvůli filtrům se ukládá. Stav `outgoing` zanikl (migrace `Version20261108140649`).
- Mimo rozsah: tolerance haléřových rozdílů, kurzové rozdíly.

## Audit

`bank_statement.imported` (entita `bank_statement_import`), `payment.matched` / `payment.assigned` /
`payment.unassigned` (entita `document` – ukazuje se v historii faktury), `bank_transaction.ignored` / `unignored`.
