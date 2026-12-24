# MCP server

Streamable HTTP na **`/mcp`**, oficiální [`mcp/sdk`](https://packagist.org/packages/mcp/sdk) `^0.10` – veškeré API SDK
je zapouzdřené v `app/Adapter/Mcp/` (při přechodu na 1.0 se mění jen tam; chování hlídá `tests/Integration/ContractTest.phpt`).

MCP session (`Mcp-Session-Id`, soubory ve `var/mcp-sessions`) je vázaná na principal, který ji otevřel
(`account:<id>/user:<id>/client:<oauth client>` z ověřeného tokenu, atribut `StreamableHttpTransport::PRINCIPAL_ATTRIBUTE`):
požadavek jiného tokenu na cizí session dostane 404. Sessions otevřené před přechodem na SDK 0.10 také 404 –
klient otevře novou. Vnořené JSON objekty argumentů předává SDK 0.10 jako `\stdClass`; `OperationTool` je před
validací vstupu převede na pole.

## Tools

Tools jsou 1:1 k aplikačním službám a vznikají ze stejného registru jako REST (`ApiOperations`):
`list_companies`, `list_invoices`, `get_invoice`, `create_invoice_draft`, `update_invoice`,
`delete_invoice`, `update_invoice_meta`, `update_invoice_categories`, `issue_invoice`, `cancel_invoice`, `record_payment`,
`delete_payment`, `get_invoice_pdf`, `get_invoice_source`; Výzvy k úhradě: `list_payment_requests`, `get_payment_request`,
`create_payment_request`, `update_payment_request`, `delete_payment_request`, `issue_payment_request`, `cancel_payment_request`, `get_payment_request_pdf`,
`record_payment_request_payment`, `delete_payment_request_payment`, `issue_invoice_from_payment_request`,
`prepare_payment_request_email`, `send_payment_request_email`, `list_payment_request_deliveries`,
`mark_payment_request_sent`, `unlock_payment_request`, `send_pending_payment_request_invoices`
([vyzvy-k-uhrade.md](vyzvy-k-uhrade.md)); Pravidelné doklady: `list_recurring_documents`, `get_recurring_document`,
`create_recurring_document`, `update_recurring_document`, `delete_recurring_document`, `pause_recurring_document`,
`resume_recurring_document`, `skip_recurring_period`, `issue_recurring_document_now`, `preview_recurring_document`,
`list_recurring_document_documents` ([pravidelne-doklady.md](pravidelne-doklady.md)); `preview_next_number`, `list_contacts`, `get_contact`, `create_contact`,
`update_contact`, `lookup_business_registry` (ARES podle IČO, [ares.md](ares.md)), `get_company_settings`, `update_company_settings`,
`upload_company_logo`, `set_company_logo_size`, `get_company_logo`, `delete_company_logo`, `get_upload_formats` (formáty příloh a loga podle
schopností serveru, [prijate-doklady.md](prijate-doklady.md#formáty-nahrávaných-souborů)), `list_number_series`, `list_units`,
`list_payment_methods`, `list_bank_accounts`; Daňový přehled: `list_tax_years`, `get_tax_overview`
(popis výslovně uvádí, že jde o orientační výpočet), `save_tax_profile`, `recalculate_tax_year`,
`get_legislation_parameters` ([legislativa.md](legislativa.md)); Banka: `import_bank_statement` (obsah souboru
v base64), `list_bank_statements`, `list_bank_transactions`, `get_bank_transaction`, `update_bank_transaction`,
`assign_bank_transaction`, `unassign_bank_transaction`, `match_bank_transactions`, `create_received_from_transaction`, `categorize_bank_transaction`, `list_payment_rules`,
`create_payment_rule`, `update_payment_rule`, `apply_payment_rules` ([bankovni-vypisy.md](bankovni-vypisy.md));
Migrace: `import_documents` (soubory ISDOC v base64, nejdřív `dryRun`), `list_document_imports` ([import-dokladu.md](import-dokladu.md));
E-maily: `prepare_invoice_email`, `send_invoice_email`, `list_invoice_deliveries`, `get_invoice_delivery`, `mark_invoice_sent`,
`unlock_invoice`, `refresh_invoice_supplier`, `get_mail_settings`, `update_mail_settings`, `send_test_email`, `list_mail_templates`,
`get_mail_template`, `update_mail_template`, `reset_mail_template`, `preview_mail_template`, `send_mail_template_preview` ([emaily.md](emaily.md));
Přijaté doklady: `list_received_documents`, `get_received_document`, `create_received_document`, `update_received_document`,
`record_received_document`, `cancel_received_document`, `delete_received_document`, `record_received_payment`, `add_document_attachment`,
`get_document_attachment` ([prijate-doklady.md](prijate-doklady.md));
Příjmy a výdaje: `get_income_expense_stats`, `list_cash_journal`, `export_cash_journal` ([prijmy-a-vydaje.md](prijmy-a-vydaje.md));
Kategorie příjmů a výdajů: `list_categories`, `create_category`, `update_category` ([kategorie-pravidla.md](kategorie-pravidla.md)).

- Argumenty = parametry cesty REST (`companyId`, `id`…) + vstup služby; JSON Schema z `Shape`.
- Výsledek v `structuredContent` (stejný JSON jako REST) a jako text. Chyba služby → `isError: true`
  s problem detail (`status`, `code`, `errors`).
- `issue_invoice`, `cancel_invoice`, `send_invoice_email`, `unlock_invoice`, `reset_mail_template`, `delete_*` mají `destructiveHint`, čtecí tools `readOnlyHint`.
- Seznam toolů je na jedné stránce (limit stránkování 500).
- `get_invoice_pdf` vrací PDF jako vložený resource (base64).
- Popisy toolů: `lang/mcp.cs.neon`.

## Resources

- `invoice://{companyId}/{documentId}` – faktura jako JSON
- `invoice-pdf://{companyId}/{documentId}` – PDF

## Autorizace

OAuth 2.1 (viz [api.md](api.md)). Bez tokenu vrací `/mcp` 401 s
`WWW-Authenticate: Bearer resource_metadata="…/.well-known/oauth-protected-resource/mcp"`; klient z metadat najde
autorizační server (`/.well-known/oauth-authorization-server`) a projde Authorization Code + PKCE.

**Identifikace klienta** – dynamická registrace (RFC 7591) je vypnutá, místo ní:

1. **CIMD** (Client ID Metadata Document): `client_id` je HTTPS URL s JSON metadaty (`client_id` = URL,
   `client_name`, `redirect_uris`, `token_endpoint_auth_method: none`, `scope`). Server ho stáhne při prvním
   autorizačním požadavku (jen HTTPS, 5 s, max. 64 kB, přesměrování jen na stejný host), ověří a uloží
   (cache 24 h). Klient musí pocházet z **povoleného zdroje** účtu (Můj účet → Aplikace → Povolené zdroje,
   např. `claude.ai`, `*.anthropic.com`), jinak `invalid_client`. Výchozí seznam je prázdný.
   Ochrana proti SSRF: nepřihlášeného uživatele `/oauth/authorize` s CIMD `client_id` nejdřív pošle na
   přihlášení a dokument se stáhne až pro přihlášeného uživatele, jehož některý účet host povoluje (jinak
   `invalid_client` bez jakéhokoli požadavku a bez záznamu klienta). Host se před každým požadavkem přeloží
   a ověří `Infrastructure\Network\OutboundGuard` – privátní a vyhrazené sítě (loopback, RFC 1918, link-local
   / cloud metadata, CGNAT, IPv6 ULA…) jsou zakázané, výjimky v `outbound.allowedNetworks` (vývoj a E2E mají
   privátní sítě povolené v `config/dev.neon` / `config/e2e.neon`, Docker `OUTBOUND_ALLOWED_NETWORKS`);
   spojení jde na ověřenou IP (bez druhého překladu DNS). Mezi zobrazením souhlasu a potvrzením drží session
   jen parametry požadavku (JSON) a při potvrzení se požadavek ověří znovu.
2. **Registrovaný klient** z Můj účet → Aplikace (veřejný s redirect URI).

Na souhlasové obrazovce uživatel vidí název a zdroj aplikace, oprávnění a vybere účet. Udělené souhlasy
a jejich odvolání jsou v **Můj účet → Přidělená oprávnění** (odvolání zneplatní access i refresh tokeny).

## Připojení klienta (příklad Claude)

1. Můj účet → Aplikace → Povolené zdroje: přidat `claude.ai` (případně `*.anthropic.com`).
2. V klientovi přidat vzdálený MCP server `https://fakturace.example.cz/mcp`.
3. Potvrdit souhlas a vybrat účet. Audit log zapisuje kanál `mcp` a `oauth_client_id`.
