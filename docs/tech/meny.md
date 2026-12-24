# Cizí měny

## Měny a kurzy

- Podporované měny: `Application\Currency\Currencies::Supported` – CZK a měny lístku ČNB se 2 desetinnými místy
  (JPY, ISK apod. ne – `DECIMAL(15,2)` a výchozí kontext `Brick\Money`).
- Kurz = **CZK za 1 jednotku** měny, `DECIMAL(12,6)`. Rozhraní `Application\Currency\ExchangeRates`, implementace
  `Infrastructure\ExchangeRate\CnbExchangeRates`: `denni_kurz.txt?date=DD.MM.YYYY` (lístek platný k datu, o víkendu
  poslední vyhlášený), kurz se dělí množstvím (100 PHP → za 1 PHP). Cache Nette (`cnb-rates`): minulé dny natrvalo,
  dnešek a budoucnost hodinu. Nedostupnost → `DomainError exchange_rate.unavailable` (uživatel zadá kurz ručně).
- Testy a E2E: `Tests\Toolkit\FixtureExchangeRates` (EUR 25, USD 23, ostatní nedostupné) v `config/test.neon`,
  `config/e2e.neon`.

## Doklad

- `document.currency` a `exchange_rate` (kurz k DUZP; u neplátce = datum vystavení), `native_total` = celkem × kurz –
  jen **odhad** pro zobrazení. Vstup `currency` (výchozí CZK – `PUT` nahrazuje celý obsah, takže i měnu)
  a `exchangeRate` (prázdné = ČNB). `Document::applyCurrency()`: CZK má vždy kurz 1, cizí měna povinný kladný kurz,
  měnu dokladu s platbami nejde změnit.
- Výchozí bankovní účet nového dokladu: výchozí účet v měně dokladu, jinak první v měně, jinak výchozí účet firmy.
  `bank_account.currency` – volba v Nastavení → Bankovní účty.
- PDF: částky ve měně dokladu (`MoneyFormatter`, vzor `ui.money.<měna>`), bankovní spojení účtu (IBAN, BIC),
  SPAYD `CC:<měna>`.

## Úhrady

`payment.amount` = uhrazená část v měně dokladu, `payment.native_amount` = CZK pro daňovou evidenci,
`payment.exchange_rate` = efektivní kurz `native / amount` (odvozený).

| Situace | `native_amount` |
| --- | --- |
| doklad v CZK | = `amount` |
| doklad v cizí měně, ruční platba s `nativeAmount` (připsáno na CZK účet) | zadaná částka, kurz ČNB nevstupuje |
| doklad v cizí měně, ruční platba bez `nativeAmount` | `amount` × kurz ČNB ke dni úhrady |
| přiřazení CZK pohybu k dokladu v cizí měně | částka pohybu; `amount` = `documentAmount`, výchozí celý nedoplatek |
| přiřazení pohybu v měně dokladu (cizí) | `amount` × kurz ČNB ke dni zaúčtování |

Pohyb v CZK počítá přiřazené částky v CZK (`Payment::amountIn()`), pohyb v měně dokladu v měně dokladu.
Daňový přehled a statistiky sčítají `native_amount`. Automatické párování v cizí měně (VS + odhad ±5 %).
