# REST API

Základ `/api/v1`, JSON (UTF-8), autentizace `Authorization: Bearer <JWT>` z OAuth 2.1.
Úplný popis: **`/api/v1/openapi.json`** (OpenAPI 3.1 generované z registru operací a DTO).

## Pravidla

- Částky jsou řetězce (`"1234.50"`), měna ISO 4217, data `YYYY-MM-DD`, časy ISO 8601.
- Firma je v cestě (`/companies/{companyId}/…`); kontakty patří účtu (`/contacts`).
- Stránkování `?page=&limit=` → `{ "items": [], "total", "page", "limit" }`.
- Parametry query (GET, DELETE) převádí `RestPresenter::normalizeQuery` podle schématu vstupu operace: celá čísla
  (`?year=2026`, `?count=3`, id), logické hodnoty (`true`/`false`/`1`/`0`); prázdný parametr = neuvedený,
  nepřevoditelná hodnota → 422 s chybou pole.
- Chyby [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) `application/problem+json`: `type`, `title`, `status`,
  `code` (stabilní kód), `detail`, u validace `errors[]` (`field`, `code`, `message`).
  422 validace · 403 chybí scope · 404 nenalezeno (i mimo tenant) · 409 doménový konflikt (např. změna vystavené faktury, `mail.duplicate` – stejný e-mail v okně).
- `POST …/issue` a `POST …/payments` přijímají `Idempotency-Key`; stejný klíč do 24 h vrátí původní odpověď
  (hlavička `Idempotent-Replayed: true`), stejný klíč s jiným tělem → 422. Klíč platí v rámci klienta, uživatele
  a scopes tokenu – jiná aplikace téhož účtu se stejným klíčem cizí uloženou odpověď nedostane.
- Tělo požadavku nejvýš 32 MB (REST, MCP i `/oauth/*`; `Content-Length` nad limit → 413 `payload-too-large`,
  Apache `LimitRequestBody` i pro chunked).

## OAuth

| Grant | Použití |
| --- | --- |
| `authorization_code` + PKCE (S256, povinné) | aplikace jménem uživatele, MCP klienti |
| `client_credentials` | vlastní skripty – důvěrný klient registrovaný v účtu |
| `refresh_token` | obnova (30 dní, rotace) |

Access token JWT RS256 platí 1 h. Scopes: `contacts:read`, `contacts:write`, `invoices:read`, `invoices:write`,
`payments:write`, `settings:read`, `settings:write`, `tax:read`, `tax:write`, `bank:read`, `bank:write`, `mail:read`,
`mail:write`, `mail:send`, `expenses:read`, `expenses:write`. Metadata: `/.well-known/oauth-authorization-server`,
`/.well-known/oauth-protected-resource/api/v1`. Revokace: `POST /oauth/revoke` (RFC 7009) vyžaduje
ověření klienta (`client_id` + `client_secret` v těle nebo HTTP Basic, veřejný klient jen `client_id`), jinak 401
`invalid_client`. Deaktivace klienta a nový secret okamžitě zneplatní všechny jeho tokeny; refresh token je
jednorázový a jeho opakované použití (krádež) zneplatní všechny tokeny uživatele u klienta.

Klienta založíte v **Můj účet → Aplikace** nebo z konzole:

```bash
bin/console oauth:client:create --account=1 --name="Skript" --confidential
```

## Endpointy

| Metoda a cesta | Operace (MCP tool) | Scope |
| --- | --- | --- |
| `GET /companies` | `list_companies` | – |
| `GET /companies/{c}/invoices?status&paymentStatus&overdue&sent&year&vatMode&query` | `list_invoices` | invoices:read |
| `POST /companies/{c}/invoices/preview` | `preview_invoice_totals` (součty a režim DPH konceptu bez uložení, [dph.md](dph.md)) | invoices:read |
| `POST /companies/{c}/invoices` (`currency`, `exchangeRate`, `categoryId`…) | `create_invoice_draft` (cizí měny: [meny.md](meny.md)) | invoices:write |
| `GET/PUT/DELETE /companies/{c}/invoices/{id}` | `get_invoice` / `update_invoice` (koncept i vystavená neodeslaná; zamčená 409) / `delete_invoice` (koncept, nebo poslední vystavená neodeslaná faktura bez plateb – číslo se uvolní) | invoices:read/write |
| `PATCH /companies/{c}/invoices/{id}` (`internalNote`, `tags`) | `update_invoice_meta` | invoices:write |
| `PUT /companies/{c}/invoices/{id}/categories` (`categoryId`, `items[]` s `position` a `categoryId`) | `update_invoice_categories` (i zamčená a stornovaná faktura) | invoices:write |
| `POST /companies/{c}/invoices/{id}/issue` (`manualNumber`) | `issue_invoice` | invoices:write |
| `POST /companies/{c}/invoices/{id}/cancel` (`reason`) | `cancel_invoice` | invoices:write |
| `POST /companies/{c}/invoices/{id}/payments` (`amount`, `nativeAmount` u cizí měny, `paidOn`…) | `record_payment` | payments:write |
| `DELETE /companies/{c}/invoices/{id}/payments/{paymentId}` | `delete_payment` | payments:write |
| `GET /companies/{c}/invoices/{id}/pdf` | `get_invoice_pdf` | invoices:read |
| `GET/POST /companies/{c}/recurring-documents`, `GET/PUT/DELETE …/{id}`, `POST …/{id}/pause`, `/resume`, `/skip`, `/issue`, `GET …/{id}/preview`, `/documents` | `list_recurring_documents`, `create_recurring_document`, `get_recurring_document`, `update_recurring_document`, `delete_recurring_document`, `pause_recurring_document`, `resume_recurring_document`, `skip_recurring_period`, `issue_recurring_document_now`, `preview_recurring_document`, `list_recurring_document_documents` – pravidelné doklady ([pravidelne-doklady.md](pravidelne-doklady.md)) | invoices:read/write |
| `GET/POST /companies/{c}/payment-requests`, `GET/PUT/DELETE …/payment-requests/{id}`, `POST …/{id}/issue`, `GET …/{id}/pdf` | `list_payment_requests`, `create_payment_request`, `get_payment_request`, `update_payment_request`, `delete_payment_request`, `issue_payment_request`, `cancel_payment_request` (`POST …/{id}/cancel`, `reason` nepovinný), `get_payment_request_pdf`, `record_payment_request_payment` / `delete_payment_request_payment` (`…/{id}/payments`; po úplné úhradě vznikne faktura), `issue_invoice_from_payment_request` (`POST …/{id}/invoice`, `issueDate`), `update_payment_request_settings` (`PUT /companies/{c}/payment-request-settings`, `autoInvoice`, `autoSendInvoice`), `prepare_payment_request_email`, `send_payment_request_email`, `list_payment_request_deliveries`, `mark_payment_request_sent`, `unlock_payment_request` (`…/{id}/emails`, `/deliveries`, `/mark-sent`, `/unlock`), `send_pending_payment_request_invoices` (`POST /companies/{c}/payment-request-invoices/send`) – výzvy k úhradě (vstup a výstup jako faktura, `periodFrom`/`periodTo`; [vyzvy-k-uhrade.md](vyzvy-k-uhrade.md)) | invoices:read/write |
| `GET /companies/{c}/invoices/{id}/source` | `get_invoice_source` (původní soubor převzaté faktury) | invoices:read |
| `GET /companies/{c}/invoices/{id}/emails/draft?templateType=` | `prepare_invoice_email` (předvyplnění: šablona, příjemci, text) | mail:read |
| `POST /companies/{c}/invoices/{id}/emails` (`templateType`, `to[]`, `cc[]`, `bcc[]`, `subject`, `bodyHtml`, `bodyText`, `attachPdf`) | `send_invoice_email` (zamkne doklad) | mail:send |
| `GET /companies/{c}/invoices/{id}/deliveries[/{deliveryId}]` | `list_invoice_deliveries`, `get_invoice_delivery` | invoices:read |
| `POST /companies/{c}/invoices/{id}/mark-sent` (`sentAt`, `note`) | `mark_invoice_sent` (zamkne doklad) | mail:send |
| `POST /companies/{c}/invoices/{id}/unlock` (`reason`) | `unlock_invoice` | mail:send + invoices:write |
| `POST /companies/{c}/invoices/{id}/refresh-supplier` | `refresh_invoice_supplier` (jen nezamčená vystavená) | invoices:write |
| `GET/PUT /companies/{c}/mail-settings`, `POST …/mail-settings/test` | `get_mail_settings`, `update_mail_settings` (heslo jen zápis), `send_test_email` | mail:read/write |
| `GET /companies/{c}/mail-templates`, `GET/PUT …/mail-templates/{type}`, `POST …/{type}/reset`, `POST …/{type}/preview`, `POST …/{type}/preview/send` (`to`) | `list_mail_templates`, `get_mail_template`, `update_mail_template`, `reset_mail_template`, `preview_mail_template`, `send_mail_template_preview` (`type` = invoice_issued, invoice_paid, payment_reminder, invoice_cancelled) | mail:read/write |
| `POST /companies/{c}/document-imports` (`files[]` s `filename` a `content` base64, `format`, `createContacts`, `dryRun`) | `import_documents` (migrace ISDOC) | invoices:write |
| `GET /companies/{c}/document-imports` | `list_document_imports` | invoices:read |
| `GET /companies/{c}/number-series`, `…/{id}/next-number?issueDate=` | `list_number_series`, `preview_next_number` | settings/invoices:read |
| `GET/POST /contacts`, `GET/PUT /contacts/{id}`, `POST /contacts/{id}/deactivate` (`bankAccounts[]` – vynechané = beze změny) | `list_contacts`, `create_contact`, `update_contact` | contacts:* |
| `GET /registry/subjects?ico=` | `lookup_business_registry` (údaje z ARES, nic neukládá) | contacts:read |
| `GET/PUT /companies/{c}/settings` | `get_company_settings`, `update_company_settings` | settings:* |
| `GET /upload-formats` | `get_upload_formats` – formáty příloh a loga, které server přijme (podle Imagicku / GD), s cílovým formátem převodu | expenses:* nebo settings:* |
| `PUT/GET/DELETE /companies/{c}/settings/logo` | `upload_company_logo` (`filename`, `content` base64 PNG/JPG ≤ 1 MB, HEIC/AVIF/WebP převedené na PNG), `get_company_logo` (obrázek), `delete_company_logo`; `PUT …/settings/logo-size` `set_company_logo_size` (`size`: small/medium/large); `hasLogo`, `logoSize` v nastavení firmy | settings:* |
| `…/bank-accounts` (`type` bank/cash), `…/units`, `…/payment-methods`, `…/number-series` (CRUD) | `list_*` | settings:* |
| `GET /companies/{c}/tax-years` | `list_tax_years` | tax:read |
| `GET /companies/{c}/tax-years/{year}?asOf&projection` | `get_tax_overview` (orientační výpočet) | tax:read |
| `PUT /companies/{c}/tax-years/{year}/profile` | `save_tax_profile` | tax:write |
| `POST /companies/{c}/tax-years/{year}/recalculate` | `recalculate_tax_year` | tax:write |
| `GET /legislation/{year}?legalForm=individual\|legal_entity` | `get_legislation_parameters` | tax:read |
| `POST /companies/{c}/bank-statements` (`content` base64, `filename`, `format`, `bankAccountId`) | `import_bank_statement` | bank:write |
| `GET /companies/{c}/bank-statements` | `list_bank_statements` | bank:read |
| `GET /companies/{c}/bank-transactions?bankAccountId&status&direction&from&to&importId&query` | `list_bank_transactions` | bank:read |
| `GET /companies/{c}/bank-transactions/{id}` | `get_bank_transaction` (platby + kandidáti) | bank:read |
| `PATCH /companies/{c}/bank-transactions/{id}` (`ignored`) | `update_bank_transaction` | bank:write |
| `POST /companies/{c}/bank-transactions/{id}/payments` (`documentId`, `amount`, `documentAmount`) | `assign_bank_transaction` | bank:write + payments:write |
| `DELETE /companies/{c}/bank-transactions/{id}/payments/{paymentId}` | `unassign_bank_transaction` | bank:write + payments:write |
| `POST /companies/{c}/bank-transactions/{id}/received-document` (obsah přijatého dokladu, vynechané z pohybu) | `create_received_from_transaction` | expenses:write + bank:write |
| `PUT /companies/{c}/bank-transactions/{id}/category` (`categoryId`, `note`) | `categorize_bank_transaction` | bank:write |
| `GET/POST /companies/{c}/payment-rules`, `GET/PUT/DELETE …/{id}`, `POST …/payment-rules/apply` | `list_payment_rules`, `create_payment_rule`, `update_payment_rule`, `apply_payment_rules` ([kategorie-pravidla.md](kategorie-pravidla.md)) | bank:read / bank:write |
| `PUT /companies/{c}/bank-settings` (`cardAutoMatch`) | `update_bank_settings` (jen REST) | bank:write / settings:write |
| `POST /companies/{c}/bank-transactions/match` (`bankAccountId`) | `match_bank_transactions` | bank:write + payments:write |
| `…/received-documents` (GET seznam/detail, POST, PUT, `POST …/{id}/record`, `…/cancel`, DELETE, `…/{id}/payments`) | `list_received_documents`, `get_received_document`, `create_received_document`, `update_received_document`, `record_received_document`, `cancel_received_document`, `delete_received_document`, `record_received_payment`, `add_document_attachment`, `get_document_attachment` (přílohy `…/{id}/attachments`; [prijate-doklady.md](prijate-doklady.md)) | expenses:read/write, payments:write |
| `GET /companies/{c}/finance/stats?year&month`, `GET …/finance/journal?year&month&from&to&categoryId&bankAccountId`, `GET …/finance/journal.csv` | `get_income_expense_stats`, `list_cash_journal`, `export_cash_journal` ([prijmy-a-vydaje.md](prijmy-a-vydaje.md)) | expenses:read |
| `GET /companies/{c}/categories?direction&onlyActive` | `list_categories` (strom skupina → kategorie) | expenses:read / invoices:read / settings:read |
| `GET /companies/{c}/categories/{id}` | `get_category` (jen REST) | expenses:read / invoices:read / settings:read |
| `POST /companies/{c}/categories`, `PUT …/{id}` (`name`, `isGroup`, `parentId`, `direction`, `taxTreatment`, `color`, `sortOrder`, `active`) | `create_category`, `update_category` | settings:write / expenses:write |
| `PUT /companies/{c}/categories/defaults` (`defaultIncomeCategoryId`, `defaultExpenseCategoryId`) | `set_default_categories` (jen REST) | settings:write / expenses:write |
| `DELETE /companies/{c}/categories/{id}` | `delete_category` (jen vlastní nepoužitá; jen REST) | settings:write / expenses:write |

Odesílání e-mailem a zámek dokladu: [emaily.md](emaily.md). Daňový přehled podrobně: [legislativa.md](legislativa.md). Import výpisů a párování: [bankovni-vypisy.md](bankovni-vypisy.md). Migrace faktur: [import-dokladu.md](import-dokladu.md). Kategorie: [kategorie-pravidla.md](kategorie-pravidla.md).

Import výpisu (soubor v base64, formát se rozpozná):

```bash
curl -X POST https://fakturace.example/api/v1/companies/1/bank-statements \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H "Idempotency-Key: $(uuidgen)" \
  -d "{\"filename\": \"vypis.gpc\", \"content\": \"$(base64 -w0 vypis.gpc)\"}"
```

## Příklad: koncept → vystavení → platba

```bash
TOKEN=$(curl -s -X POST https://fakturace.example.cz/oauth/token \
  -d grant_type=client_credentials -d client_id=app_… -d client_secret=… | jq -r .access_token)
API=https://fakturace.example.cz/api/v1

curl -s $API/companies -H "Authorization: Bearer $TOKEN"

curl -s -X POST $API/companies/1/invoices -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{
  "customer": {"name": "ACME s.r.o.", "ico": "27082440", "city": "Praha"},
  "items": [{"name": "Vývoj", "quantity": "10.5", "unit": "h", "unitPrice": "1200.00"}]
}'

curl -s -X POST $API/companies/1/invoices/42/issue -H "Authorization: Bearer $TOKEN" -H 'Idempotency-Key: issue-42'
curl -s -X POST $API/companies/1/invoices/42/payments -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -H 'Idempotency-Key: pay-42-1' -d '{"amount": "12600.00", "paidOn": "2026-03-10"}'
curl -s $API/companies/1/invoices/42/pdf -H "Authorization: Bearer $TOKEN" -o faktura.pdf
```

## Přidání nové operace

Nová služba v `app/Application/…` + jeden záznam `Operation` v `app/Adapter/Api/ApiOperations.php`
(+ popis toolu v `lang/mcp.cs.neon`). Endpoint, MCP tool, JSON Schema i OpenAPI vzniknou z té jedné definice.
