# Datový model

MySQL 8, InnoDB, `utf8mb4_0900_ai_ci`. PK `id` BIGINT UNSIGNED, `created_at`/`updated_at` nastavuje
`TimestampListener` z `Clock`. Schéma se mění jen migracemi (`migrations/`, `make migration`).

## Konvence

- **Peníze**: embeddable `Model\Shared\Money` → `<pole>_amount` DECIMAL(15,2) (řetězec) + `<pole>_currency` CHAR(3);
  výpočty jen přes `Brick\Money` v `DocumentCalculator`, nikdy float.
- **Snapshot stran**: `PartySnapshot` dvakrát na dokladu (`supplier_*`, `customer_*`), banka dodavatele `BankSnapshot`
  (`supplier_bank_account_number`, `…_bank_code`, `…_iban`, `…_bic`), navíc `supplier_registry_text`,
  `supplier_vat_payer`, `supplier_phone`. PDF i API čtou jen snapshot.
- **Výčty**: sloupce MySQL `ENUM` (DBAL `enum` s `values`) mapované na PHP backed enum.
- **Tenant**: `account` vlastní uživatele (`account_user`), firmy a kontakty; ostatní obchodní data mají `company_id`.
- **Přihlášení**: `user.totp_*` (zašifrovaný klíč TOTP, poslední použitý krok), `user_recovery_code` (HMAC záložních
  kódů), `user.passkey_handle` a `user_passkey` (WebAuthn credentials) – viz [zabezpeceni-prihlaseni.md](zabezpeceni-prihlaseni.md).
- **Banka**: `bank_statement_import` (dávka importu), `bank_transaction` (pohyb, `external_id` unikátní v rámci účtu,
  `match_status`), `payment.bank_transaction_id` – viz [bankovni-vypisy.md](bankovni-vypisy.md).
- **Migrace dokladů**: `document_import` (dávka: směr, formát, počty), `document.import_id` a `document.source_file_id`
  (původní soubor, `stored_file.kind = import_source`) – viz [import-dokladu.md](import-dokladu.md).
- **E-maily a zámek**: `document.sent_at` / `locked_at`, `mail_settings` (SMTP firmy, heslo šifrované), `mail_template`
  (LONGTEXT), `document_delivery` (historie odeslání), `contact.billing_emails` (JSON) – viz [emaily.md](emaily.md).
- **DPH**: `company_vat_registration` (intervaly plátce / identifikované osoby od–do, DIČ, zdaňovací období) – stav
  firmy k datu, viz [dph.md](dph.md); na dokladech připravené `vat_mode`, `vat_rate`, `document_vat_summary`.
- **Rezerva**: `account_user.role` (členové účtu mají zatím plný přístup).

## Tabulky

Generováno: `bin/console docs:data-model` (z Doctrine metadat).

<!-- datovy-model:start -->

### `account`

`App\Model\Account\Account`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| name | string(255) |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |

### `account_user`

`App\Model\Account\AccountUser`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| role | string(20) | ano |
| account_id | FK → `account` |  |
| user_id | FK → `user` |  |

### `audit_log`

`App\Model\Audit\AuditLogEntry`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| account_id | bigint |  |
| company_id | bigint | ano |
| user_id | bigint | ano |
| oauth_client_id | string(100) | ano |
| channel | enum |  |
| action | string(60) |  |
| entity_type | string(60) |  |
| entity_id | bigint | ano |
| payload | json |  |
| created_at | datetime_immutable |  |

### `bank_account`

`App\Model\Company\BankAccount`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| name | string(255) |  |
| currency | string(3) |  |
| type | enum |  |
| account_number | string(20) | ano |
| bank_code | string(4) | ano |
| iban | string(34) | ano |
| bic | string(11) | ano |
| is_default | boolean |  |
| pairing_enabled | boolean |  |
| active | boolean |  |
| sort_order | integer |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |

### `bank_statement_import`

`App\Model\Payment\BankStatementImport`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| format | string(20) |  |
| filename | string(255) |  |
| sha256 | string(64) |  |
| statement_number | string(20) | ano |
| period_from | date_immutable | ano |
| period_to | date_immutable | ano |
| opening_balance | decimal | ano |
| closing_balance | decimal | ano |
| transaction_count | integer |  |
| imported_count | integer |  |
| duplicate_count | integer |  |
| matched_count | integer |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| bank_account_id | FK → `bank_account` |  |
| created_by_id | FK → `user` | ano |

### `bank_transaction`

`App\Model\Payment\BankTransaction`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| booked_on | date_immutable |  |
| counterparty_account | string(40) | ano |
| counterparty_bank_code | string(4) | ano |
| counterparty_name | string(255) | ano |
| variable_symbol | string(10) | ano |
| constant_symbol | string(10) | ano |
| specific_symbol | string(10) | ano |
| message | text | ano |
| external_id | string(100) |  |
| source | enum |  |
| raw_data | json |  |
| match_status | enum |  |
| note | string(255) | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| amount_amount | decimal |  |
| amount_currency | string(3) |  |
| bank_account_id | FK → `bank_account` |  |
| import_batch_id | FK → `bank_statement_import` | ano |
| category_id | FK → `finance_category` | ano |
| payment_rule_id | FK → `payment_rule` | ano |
| counterpart_transaction_id | FK → `bank_transaction` | ano |

### `company`

`App\Model\Company\Company`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| name | string(255) |  |
| legal_form | enum |  |
| ico | string(8) | ano |
| dic | string(12) | ano |
| registry_text | text |  |
| email | string(255) | ano |
| phone | string(50) | ano |
| web | string(255) | ano |
| default_due_days | integer |  |
| default_currency | string(3) |  |
| default_note_before | text |  |
| default_note_footer | text |  |
| logo_size | enum |  |
| bank_card_auto_match | boolean |  |
| proforma_auto_invoice | boolean |  |
| proforma_auto_send_invoice | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| street | string(255) |  |
| city | string(255) |  |
| zip | string(20) |  |
| country | string(2) |  |
| account_id | FK → `account` |  |
| logo_file_id | FK → `stored_file` | ano |
| default_income_category_id | FK → `finance_category` | ano |
| default_expense_category_id | FK → `finance_category` | ano |

### `company_vat_registration`

`App\Model\Company\VatRegistration`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| status | enum |  |
| valid_from | date_immutable |  |
| valid_to | date_immutable | ano |
| dic | string(14) |  |
| tax_period | enum | ano |
| note | text |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| created_by_id | FK → `user` | ano |

### `contact`

`App\Model\Contact\Contact`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| name | string(255) |  |
| ico | string(8) | ano |
| dic | string(14) | ano |
| email | string(255) | ano |
| billing_emails | json |  |
| phone | string(50) | ano |
| default_due_days | integer | ano |
| note | text |  |
| active | boolean |  |
| vat_payer | boolean | ano |
| vat_unreliable | boolean | ano |
| vat_checked_at | datetime_immutable | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| street | string(255) |  |
| city | string(255) |  |
| zip | string(20) |  |
| country | string(2) |  |
| account_id | FK → `account` |  |

### `contact_bank_account`

`App\Model\Contact\ContactBankAccount`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| account_number | string(40) | ano |
| bank_code | string(4) | ano |
| iban | string(34) | ano |
| bic | string(11) | ano |
| is_default | boolean |  |
| note | string(255) |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| contact_id | FK → `contact` |  |

### `document`

`App\Model\Document\Document`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| type | enum |  |
| direction | enum |  |
| supplier_number | string(50) | ano |
| received_at | date_immutable | ano |
| vat_deductible | boolean |  |
| vat_deduction_ratio | smallint |  |
| vat_deduction_period | string(7) | ano |
| tax_deductible | boolean | ano |
| prices_include_vat | boolean |  |
| declared_total | decimal | ano |
| status | enum |  |
| payment_status | enum |  |
| number | string(20) | ano |
| variable_symbol | string(10) | ano |
| constant_symbol | string(10) | ano |
| specific_symbol | string(10) | ano |
| issue_date | date_immutable |  |
| taxable_supply_date | date_immutable | ano |
| due_date | date_immutable |  |
| period_from | date_immutable | ano |
| period_to | date_immutable | ano |
| currency | string(3) |  |
| exchange_rate | decimal |  |
| language | string(2) |  |
| rounding | enum |  |
| vat_mode | enum |  |
| correction_reason | string(255) | ano |
| vat_total_native | decimal | ano |
| reverse_charge | boolean |  |
| exemption_reason | string(255) | ano |
| supplier_registry_text | text |  |
| supplier_vat_payer | boolean |  |
| supplier_vat_status | enum |  |
| supplier_phone | string(50) | ano |
| note_before | text |  |
| note_footer | text |  |
| internal_note | text |  |
| tags | json |  |
| settled_at | datetime_immutable | ano |
| settled_amount | decimal | ano |
| content_hash | string(64) | ano |
| pdf_template_version | string(10) | ano |
| supplier_logo_size | enum |  |
| issued_at | datetime_immutable | ano |
| cancelled_at | datetime_immutable | ano |
| cancelled_reason | string(255) | ano |
| sent_at | datetime_immutable | ano |
| locked_at | datetime_immutable | ano |
| deleted_at | datetime_immutable | ano |
| deleted_number | string(20) | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| subtotal_amount | decimal |  |
| subtotal_currency | string(3) |  |
| vat_total_amount | decimal |  |
| vat_total_currency | string(3) |  |
| rounding_adjustment_amount | decimal |  |
| rounding_adjustment_currency | string(3) |  |
| total_amount | decimal |  |
| total_currency | string(3) |  |
| native_total_amount | decimal |  |
| native_total_currency | string(3) |  |
| paid_amount_amount | decimal |  |
| paid_amount_currency | string(3) |  |
| supplier_name | string(255) |  |
| supplier_ico | string(8) | ano |
| supplier_dic | string(14) | ano |
| supplier_street | string(255) |  |
| supplier_city | string(255) |  |
| supplier_zip | string(20) |  |
| supplier_country | string(2) |  |
| supplier_email | string(255) | ano |
| supplier_bank_account_number | string(20) | ano |
| supplier_bank_code | string(4) | ano |
| supplier_iban | string(34) | ano |
| supplier_bic | string(11) | ano |
| customer_name | string(255) |  |
| customer_ico | string(8) | ano |
| customer_dic | string(14) | ano |
| customer_street | string(255) |  |
| customer_city | string(255) |  |
| customer_zip | string(20) |  |
| customer_country | string(2) |  |
| customer_email | string(255) | ano |
| company_id | FK → `company` |  |
| number_series_id | FK → `number_series` | ano |
| contact_id | FK → `contact` | ano |
| payment_method_id | FK → `payment_method` | ano |
| bank_account_id | FK → `bank_account` | ano |
| category_id | FK → `finance_category` | ano |
| related_document_id | FK → `document` | ano |
| recurring_document_id | FK → `recurring_document` | ano |
| pdf_file_id | FK → `stored_file` | ano |
| supplier_logo_file_id | FK → `stored_file` | ano |
| issued_by_id | FK → `user` | ano |
| created_by_id | FK → `user` | ano |
| import_id | FK → `document_import` | ano |
| source_file_id | FK → `stored_file` | ano |

### `document_attachment`

`App\Model\Document\DocumentAttachment`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| is_primary | boolean |  |
| sort_order | integer |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| document_id | FK → `document` |  |
| file_id | FK → `stored_file` |  |
| created_by_id | FK → `user` | ano |

### `document_delivery`

`App\Model\Mail\DocumentDelivery`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| method | enum |  |
| status | enum |  |
| template_type | enum | ano |
| recipients | json |  |
| cc | json |  |
| bcc | json |  |
| subject | string(255) | ano |
| body_html | text(4294967295) | ano |
| body_text | text(4294967295) | ano |
| message_id | string(255) | ano |
| error | text | ano |
| note | string(255) | ano |
| sent_at | datetime_immutable |  |
| channel | enum |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| document_id | FK → `document` |  |
| attachment_id | FK → `stored_file` | ano |
| created_by_id | FK → `user` | ano |

### `document_import`

`App\Model\DocumentImport\DocumentImport`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| direction | enum |  |
| format | string(20) |  |
| filename | string(255) |  |
| document_count | integer |  |
| imported_count | integer |  |
| duplicate_count | integer |  |
| failed_count | integer |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| created_by_id | FK → `user` | ano |

### `document_item`

`App\Model\Document\DocumentItem`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| position | integer |  |
| name | string(255) |  |
| quantity | decimal |  |
| unit_code | string(10) |  |
| vat_rate | decimal | ano |
| vat_amount_amount | decimal | ano |
| vat_amount_currency | string(3) | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| unit_price_amount | decimal |  |
| unit_price_currency | string(3) |  |
| line_total_amount | decimal |  |
| line_total_currency | string(3) |  |
| line_total_with_vat_amount | decimal |  |
| line_total_with_vat_currency | string(3) |  |
| document_id | FK → `document` |  |
| category_id | FK → `finance_category` | ano |

### `document_vat_summary`

`App\Model\Document\DocumentVatSummary`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| vat_rate | decimal |  |
| base_native | decimal | ano |
| vat_native | decimal | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| base_amount | decimal |  |
| base_currency | string(3) |  |
| vat_amount | decimal |  |
| vat_currency | string(3) |  |
| document_id | FK → `document` |  |

### `finance_category`

`App\Model\Finance\FinanceCategory`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| code | string(50) | ano |
| name | string(100) |  |
| direction | enum |  |
| tax_treatment | enum |  |
| is_group | boolean |  |
| color | string(7) | ano |
| sort_order | integer |  |
| active | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| parent_id | FK → `finance_category` | ano |

### `idempotency_key`

`App\Infrastructure\Api\IdempotencyKey`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| account_id | bigint |  |
| idempotency_key | string(255) |  |
| request_hash | string(64) |  |
| response | json |  |
| created_at | datetime_immutable |  |

### `login_attempt`

`App\Infrastructure\Security\LoginAttempt`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| email | string(255) |  |
| ip | string(45) |  |
| attempted_at | datetime_immutable |  |

### `mail_fingerprint`

`App\Model\Mail\MailFingerprint`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| fingerprint | string(64) |  |
| sent_at | datetime_immutable |  |
| company_id | FK → `company` |  |

### `mail_settings`

`App\Model\Mail\MailSettings`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| enabled | boolean |  |
| smtp_host | string(255) |  |
| smtp_port | smallint |  |
| smtp_encryption | enum |  |
| smtp_username | string(255) | ano |
| smtp_password_encrypted | text | ano |
| from_email | string(255) |  |
| from_name | string(255) |  |
| reply_to | string(255) | ano |
| bcc_self | boolean |  |
| last_test_at | datetime_immutable | ano |
| last_test_ok | boolean | ano |
| last_test_error | text | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |

### `mail_template`

`App\Model\Mail\MailTemplate`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| type | enum |  |
| subject | string(255) |  |
| body_html | text(4294967295) |  |
| body_text | text(4294967295) | ano |
| attach_pdf | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| updated_by_id | FK → `user` | ano |

### `number_series`

`App\Model\NumberSeries\NumberSeries`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| document_type | enum |  |
| code | string(10) |  |
| name | string(100) |  |
| format | string(50) |  |
| reset_period | enum |  |
| is_default | boolean |  |
| active | boolean |  |
| direction | enum |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |

### `number_series_counter`

`App\Model\NumberSeries\NumberSeriesCounter`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| period_key | string(7) |  |
| last_number | integer |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| number_series_id | FK → `number_series` |  |

### `oauth_access_token`

`App\Infrastructure\OAuth\Entity\OAuthAccessToken`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| identifier | string(100) |  |
| expires_at | datetime_immutable |  |
| revoked | boolean |  |
| created_at | datetime_immutable |  |
| client_identifier | string(255) |  |
| user_id | bigint | ano |
| account_id | bigint |  |
| scopes | json |  |

### `oauth_auth_code`

`App\Infrastructure\OAuth\Entity\OAuthAuthCode`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| identifier | string(100) |  |
| expires_at | datetime_immutable |  |
| revoked | boolean |  |
| created_at | datetime_immutable |  |
| client_identifier | string(255) |  |
| user_identifier | string(50) |  |

### `oauth_client`

`App\Infrastructure\OAuth\Entity\OAuthClient`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| identifier | string(255) |  |
| account_id | bigint | ano |
| name | string(255) |  |
| kind | enum |  |
| is_confidential | boolean |  |
| secret_hash | string(255) | ano |
| redirect_uris | json |  |
| scopes | json |  |
| metadata_url | string(1024) | ano |
| metadata | json | ano |
| metadata_fetched_at | datetime_immutable | ano |
| active | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |

### `oauth_client_source`

`App\Infrastructure\OAuth\Entity\OAuthClientSource`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| account_id | bigint |  |
| host_pattern | string(255) |  |
| enabled | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |

### `oauth_consent`

`App\Infrastructure\OAuth\Entity\OAuthConsent`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| last_used_at | datetime_immutable | ano |
| revoked_at | datetime_immutable | ano |
| user_id | bigint |  |
| account_id | bigint |  |
| client_identifier | string(255) |  |
| scopes | json |  |
| granted_at | datetime_immutable |  |

### `oauth_refresh_token`

`App\Infrastructure\OAuth\Entity\OAuthRefreshToken`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| identifier | string(100) |  |
| expires_at | datetime_immutable |  |
| revoked | boolean |  |
| created_at | datetime_immutable |  |
| access_token_identifier | string(100) |  |

### `oauth_scope`

`App\Infrastructure\OAuth\Entity\OAuthScope`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| identifier | string(50) |  |

### `payment`

`App\Model\Payment\Payment`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| paid_on | date_immutable |  |
| exchange_rate | decimal |  |
| note | text |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| amount_amount | decimal |  |
| amount_currency | string(3) |  |
| native_amount_amount | decimal |  |
| native_amount_currency | string(3) |  |
| company_id | FK → `company` |  |
| document_id | FK → `document` |  |
| bank_transaction_id | FK → `bank_transaction` | ano |
| bank_account_id | FK → `bank_account` | ano |
| payment_method_id | FK → `payment_method` | ano |
| created_by_id | FK → `user` | ano |

### `payment_method`

`App\Model\Company\PaymentMethod`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| code | enum |  |
| label | string(100) |  |
| rounding | enum |  |
| show_bank_details | boolean |  |
| show_qr | boolean |  |
| is_default | boolean |  |
| active | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |

### `payment_rule`

`App\Model\Payment\PaymentRule`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| name | string(100) |  |
| priority | integer |  |
| direction | enum |  |
| counterparty_account | string(40) | ano |
| counterparty_bank_code | string(4) | ano |
| variable_symbol | string(10) | ano |
| specific_symbol | string(10) | ano |
| constant_symbol | string(10) | ano |
| message_contains | string(100) | ano |
| amount_from | decimal | ano |
| amount_to | decimal | ano |
| note | string(255) |  |
| active | boolean |  |
| last_applied_at | datetime_immutable | ano |
| applied_count | integer |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| bank_account_id | FK → `bank_account` | ano |
| category_id | FK → `finance_category` |  |

### `recurring_document`

`App\Model\Recurring\RecurringDocument`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| name | string(255) |  |
| output_type | enum |  |
| currency | string(3) |  |
| vat_mode | enum | ano |
| due_days | smallint |  |
| note_before | text |  |
| note_footer | text |  |
| tags | json |  |
| constant_symbol | string(10) | ano |
| specific_symbol | string(10) | ano |
| interval_unit | enum |  |
| interval_count | smallint |  |
| starts_on | date_immutable |  |
| ends_on | date_immutable | ano |
| max_occurrences | integer | ano |
| issue_offset_days | smallint |  |
| bill_in_arrears | boolean |  |
| issue_mode | enum |  |
| period_index | integer |  |
| occurrences | integer |  |
| next_issue_on | date_immutable | ano |
| active | boolean |  |
| last_run_at | datetime_immutable | ano |
| last_error | text | ano |
| last_error_params | json | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |
| contact_id | FK → `contact` |  |
| number_series_id | FK → `number_series` | ano |
| bank_account_id | FK → `bank_account` | ano |
| payment_method_id | FK → `payment_method` | ano |
| category_id | FK → `finance_category` | ano |
| created_by_id | FK → `user` | ano |

### `recurring_document_item`

`App\Model\Recurring\RecurringDocumentItem`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| position | smallint |  |
| name | string(255) |  |
| quantity | decimal |  |
| unit_code | string(10) |  |
| unit_price | decimal |  |
| vat_rate | string(4) | ano |
| recurring_document_id | FK → `recurring_document` |  |
| category_id | FK → `finance_category` | ano |

### `registration_attempt`

`App\Infrastructure\Security\RegistrationAttempt`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| ip | string(45) |  |
| attempted_at | datetime_immutable |  |

### `stored_file`

`App\Model\File\StoredFile`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| account_id | bigint |  |
| company_id | bigint | ano |
| kind | enum |  |
| path | string(255) |  |
| filename | string(255) |  |
| mime | string(100) |  |
| size | integer |  |
| sha256 | string(64) |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |

### `tax_year_other_income`

`App\Model\Tax\TaxYearOtherIncome`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| position | smallint |  |
| kind | enum |  |
| label | string(255) |  |
| actual_to_date | boolean |  |
| income_amount | decimal |  |
| income_currency | string(3) |  |
| expenses_amount | decimal |  |
| expenses_currency | string(3) |  |
| withheld_tax_amount | decimal |  |
| withheld_tax_currency | string(3) |  |
| profile_id | FK → `tax_year_profile` |  |

### `tax_year_profile`

`App\Model\Tax\TaxYearProfile`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| year | smallint |  |
| expense_method | enum |  |
| apply_taxpayer_credit | boolean |  |
| children_count | smallint |  |
| mortgage_contract_before_2021 | boolean |  |
| activity_months | json |  |
| side_activity_reason | string(20) | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| mortgage_interest_amount | decimal |  |
| mortgage_interest_currency | string(3) |  |
| retirement_dps_amount | decimal |  |
| retirement_dps_currency | string(3) |  |
| retirement_dip_life_amount | decimal |  |
| retirement_dip_life_currency | string(3) |  |
| company_id | FK → `company` |  |
| updated_by_id | FK → `user` | ano |

### `tax_year_snapshot`

`App\Model\Tax\TaxYearSnapshot`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| as_of | date_immutable |  |
| is_closed | boolean |  |
| input | json |  |
| result | json |  |
| rules_fingerprint | string(64) |  |
| parameters | json |  |
| created_at | datetime_immutable |  |
| profile_id | FK → `tax_year_profile` |  |
| created_by_id | FK → `user` | ano |

### `unit`

`App\Model\Company\Unit`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| code | string(10) |  |
| label | string(50) |  |
| sort_order | integer |  |
| active | boolean |  |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| company_id | FK → `company` |  |

### `user`

`App\Model\Account\User`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| email | string(255) |  |
| password_hash | string(255) |  |
| name | string(255) |  |
| last_login_at | datetime_immutable | ano |
| session_version | integer |  |
| totp_secret | string(255) | ano |
| totp_enabled_at | datetime_immutable | ano |
| totp_last_step | bigint | ano |
| passkey_handle | string(64) | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |

### `user_passkey`

`App\Model\Account\Passkey`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| credential_id | string(255) |  |
| record | text |  |
| name | string(100) |  |
| last_used_at | datetime_immutable | ano |
| created_at | datetime_immutable |  |
| updated_at | datetime_immutable |  |
| user_id | FK → `user` |  |

### `user_recovery_code`

`App\Model\Account\RecoveryCode`

| Sloupec | Typ | NULL |
| --- | --- | --- |
| id | bigint |  |
| code_hash | string(64) |  |
| used_at | datetime_immutable | ano |
| user_id | FK → `user` |  |

<!-- datovy-model:end -->
