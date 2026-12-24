# Odesílání dokladů e-mailem a zámek dokladu

Rozhodnutí: [ADR 0006](../adr/0006-zamek-dokladu-odeslanim.md).

## Zámek místo neměnnosti od vystavení

Neměnnost obsahu se váže na **zámek** (`document.locked_at`), ne na stav `issued`. Zamyká úspěšné odeslání
e-mailem, ruční označení „odesláno“ (`MarkInvoiceSentHandler`) a import; stornovaný doklad je zamčený vždy.
`document.sent_at` je čas prvního odeslání a odemknutím se nemění.

- `Document::assertEditable()` ve všech mutacích obsahu (`isLocked()` = `locked_at` nebo storno); `assertDraft()`
  zůstává pro smazání konceptu a vystavení.
- `Document::updateIssued()` – úprava vystaveného nezamčeného dokladu: obsah jako u konceptu, ale číslo, řada a VS
  se nemění (`invoice.edit.immutable_field`), datum vystavení jen v období čítače řady (`invoice.edit.issue_date_period`;
  převzatý doklad bez řady období nehlídá, mapper u vystaveného dokladu výchozí řadu nedoplňuje – `defaultSeries`),
  snapshot odběratele z kontaktu, banka ze zvoleného účtu, nový `content_hash`. Snapshot dodavatele se **nemění**;
  obnoví ho jen `Document::refreshSupplier()` (`RefreshInvoiceSupplierHandler`, tlačítko v detailu).
- PDF: `InvoicePdfService::storeRevision()` uloží nový `stored_file` s vlastní cestou (`…-r<čas>.pdf`), doklad na něj
  přepne `replacePdf()`; starý soubor zůstává (úložiště se nemaže), jeho id je v auditu `document.issued_updated`.
- `DocumentImmutabilityListener`: zamčený / stornovaný doklad smí změnit jen `Document::MutableAfterLock`; vystavený
  nezamčený nesmí změnit `Document::ImmutableAfterIssue` (číslo, řada, VS, firma, typ, `issued_*`, vazby importu).
- Triggery `document_item_before_*` testují `locked_at IS NOT NULL OR status = 'cancelled'`.
- Migrace `Version20261108091426` zamkla všechny do té doby vystavené a stornované doklady
  (`sent_at = locked_at = issued_at`) se záznamem odeslání `import`.

## Model

| Tabulka | Obsah |
| --- | --- |
| `mail_settings` | SMTP a odesílatel firmy (1:1), `smtp_password_encrypted` zašifrované (`SodiumSecretSealer`, klíč `config/keys/oauth-encryption.key`, účel `smtp-password`), výsledek posledního testu |
| `mail_template` | šablona per firma a typ (`invoice_issued`, `invoice_paid`, `payment_reminder`, `invoice_cancelled`; výzvy `proforma_issued`, `proforma_reminder`, `proforma_cancelled`, `invoice_from_proforma`; opravný doklad `correction_issued`): předmět, `body_html`, `body_text` (NULL = odvodit z HTML, LONGTEXT), `attach_pdf` |
| `document_delivery` | záznam odeslání: `method` email / manual / import, `status` sent / failed, příjemci, otisk předmětu a těla, příloha, `message_id`, chyba, poznámka |
| `contact.billing_emails` | JSON seznam příjemců faktur; prázdný = `contact.email` (`Contact::recipientEmails()`) |
| `document.sent_at`, `document.locked_at` | první odeslání, zámek |

Firma bez záznamu `mail_template` používá výchozí text (`Model\Mail\MailTemplateDefaults`, česky jako ostatní
výchozí číselníky); `CreateCompanyHandler` výchozí šablony založí, `ResetMailTemplateHandler` záznam smaže.
Nový typ e-mailu = nový case `MailTemplateType` + výchozí text + překlad `ui.invoice.template_type.*`.

## Zástupné symboly

`Application\Mail\MailTemplateRenderer`: `{{klíč}}` z pevného seznamu `Placeholders` (hodnoty z `InvoiceDto`,
české formáty), v HTML escapované, `{{items}}` = tabulka / odrážky, textová verze odvozená z HTML (`htmlToText`).
Neznámý symbol → `ValidationFailed` `mail.template.unknown_placeholder` při uložení šablony i před odesláním.
Žádná logika v šablonách (podmínky, cykly) – při potřebě přejít na Latte sandbox.

Výzvy k úhradě ([vyzvy-k-uhrade.md](vyzvy-k-uhrade.md)): u výzvy vrací `invoice.*` údaje výzvy; navíc
`document.type_label` (Výzva k úhradě / Faktura / Faktura – daňový doklad podle plátcovství), `document.period`,
`document.period_note` („ za období …“ nebo prázdné), `proforma.number` (u faktury z výzvy číslo výzvy) a
`proforma.after_payment` (věta, že po úhradě přijde faktura, u plátce daňový doklad). Které šablony jdou k dokladu,
určuje `MailTemplateType::allowedFor(status, type, fromProforma)` – výzva jen své, `invoice_from_proforma` jen
faktura vzniklá z výzvy; výchozí šablona `InvoiceEmailComposer::defaultTemplate` (výzva: zrušená → zrušení, po
splatnosti → připomínka; uhrazená faktura z výzvy → `invoice_from_proforma`). Náhled šablony výzvy je nad poslední
vystavenou výzvou.

Opravný daňový doklad ([dph.md](dph.md)) má jen šablonu `correction_issued` (stornovaný koncept `invoice_cancelled`);
symboly `invoice.taxable_supply_date` (DUZP opravy), `correction.original_number` (opravovaná faktura) a
`correction.reason`. Náhled je nad posledním vystaveným opravným dokladem.

**QR platba v e-mailu** (`{{qr}}`): obrázek nejde dát jako `data:` URI (Gmail a Outlook je v `<img>` blokují) ani
jako URL (vyžadovalo by veřejný endpoint). Používá se **vložená příloha s Content-ID** (`multipart/related`,
`<img src="cid:qr-platba">`), kterou zobrazují všichni běžní klienti. Renderer vrátí `RenderedMailDto::$inlineImages`
(cid → PNG z `QrPaymentImage`, SPAYD z `SpaydBuilder::forInvoice`), `NetteSmtpMailer` je přidá přes
`Message::addEmbeddedFile()` a přepíše cid na vygenerované Content-ID; pro náhled v aplikaci, otisk v historii
odeslání a REST/MCP se cid nahradí data URI (`bodyHtmlInline()`). V textové verzi je SPAYD řetězec.
Výchozí HTML šablon (`MailTemplateDefaults::layout()`) je tabulkový e-mailový layout s inline styly (bez `<style>`
a externích obrázků), barevná hlavička, box s částkou, tabulka položek, QR a patička; textová verze je napsaná zvlášť.
Šablona je **fragment** bez `<html>`/`<body>` – do dokumentu ji obalí `MailTemplateRenderer::document()`, protože
WYSIWYG editor by obal zahodil.

**WYSIWYG editor**: `textarea[data-html-editor]` (šablona v nastavení, dialog odeslání) nahrazuje Jodit
(`assets/js/htmlEditor.ts`, MIT, dynamický import – v hlavním bundle není), režim iframe s vlastními styly, bez
čištění inline stylů (`cleanHTML`), tlačítko Zdroj pro HTML. Hodnota se zapisuje do původní textarea; zástupné symboly
se vkládají přes `textarea.htmlEditor.insert()`; po překreslení snippetu Naja se editory inicializují znovu.

## Odeslání

`SendInvoiceEmailHandler` ve třech krocích: (A) transakce – doklad (`issued`, nebo `cancelled` jen se šablonou
storna), `SmtpConnectionFactory` (rozšifrování hesla, `mail.not_configured`), vykreslení, příjemci
(`InvoiceEmailComposer::recipients`: fakturační e-maily kontaktu → e-mail kontaktu → snapshot odběratele), PDF
z úložiště; (B) `Mailer::send()` mimo transakci (`Infrastructure\Mail\NetteSmtpMailer`, `nette/mail` `SmtpMailer`
sestavený per odeslání, timeout 20 s); (C) transakce – `document_delivery` a při úspěchu `Document::markSent()`,
audit `document.email_sent` / `document.email_failed`. Selhání SMTP → `MailSendFailed` (`mail.send_failed`, REST 502,
MCP `isError`), doklad zůstává nezamčený.

**Duplicity** (`Application\Mail\MailDeduplicator`, tabulka `mail_fingerprint`): před SMTP se spočítá otisk zprávy
(SHA-256 ze SMTP účtu, odesílatele, Reply-To, adres seřazených bez ohledu na velikost písmen, předmětu, HTML, textu
a příloh včetně obsahu) a porovná s odeslanými ve firmě za posledních `mail.duplicateWindow` minut (výchozí 60,
0 = vypnuto). Shoda → `mail.duplicate` (REST 409, MCP `isError`, v textu čas odeslání a za kolik minut to půjde
znovu), nic se neodešle, nevznikne `document_delivery` ani zámek, jen audit `document.email_duplicate`
(`mail_settings.test_duplicate`, `mail_template.preview_duplicate`). Kontrola a zápis otisku běží pod zámkem
`mail_settings` firmy (`SELECT … FOR UPDATE`), takže souběžné dvojí odeslání projde jen jednou; selhání SMTP otisk
smaže (opakování projde hned). Platí pro fakturu, zkušební e-mail i odeslání náhledu šablony; staré otisky se
uklízí při zápisu (starší než okno + 1 den). Idempotency-Key v REST zůstává – opakovaný požadavek se stejným klíčem
vrátí původní odpověď, bez klíče zasáhne kontrola duplicity.

V testech je `Mailer` nahrazen `Infrastructure\Mail\CollectingMailer` (`config/test.neon`); E2E a vývoj používají
Mailpit – službu compose (`mailpit:1025`, API `http://mailpit:8025`; vývoj
`docker/docker-compose.traefik.example.yml`, CI `docker/docker-compose.ci.yml`). Demo seed nastaví firmě Mailpit a starší faktury označí jako odeslané.

## Služby, API a scopes

| Služba | REST | MCP tool | Scope |
| --- | --- | --- | --- |
| `UpdateInvoiceHandler` | `PUT /invoices/{id}` | `update_invoice` | invoices:write |
| `RefreshInvoiceSupplierHandler` | `POST /invoices/{id}/refresh-supplier` | `refresh_invoice_supplier` | invoices:write |
| `PrepareInvoiceEmailQuery` | `GET /invoices/{id}/emails/draft` | `prepare_invoice_email` | mail:read |
| `SendInvoiceEmailHandler` | `POST /invoices/{id}/emails` (Idempotency-Key) | `send_invoice_email` | mail:send |
| `ListDocumentDeliveriesQuery` | `GET /invoices/{id}/deliveries[/{deliveryId}]` | `list_invoice_deliveries`, `get_invoice_delivery` | invoices:read |
| `MarkInvoiceSentHandler` | `POST /invoices/{id}/mark-sent` | `mark_invoice_sent` | mail:send |
| `UnlockInvoiceHandler` | `POST /invoices/{id}/unlock` | `unlock_invoice` | mail:send |
| `GetMailSettingsQuery` / `UpdateMailSettingsHandler` | `GET/PUT /mail-settings` | `get_mail_settings`, `update_mail_settings` | mail:read / mail:write |
| `SendTestEmailHandler` | `POST /mail-settings/test` | `send_test_email` | mail:write |
| `SendMailTemplatePreviewHandler` | `POST /mail-templates/{type}/preview/send` (`to`, návrh) | `send_mail_template_preview` | mail:write |
| `ListMailTemplatesQuery` / `UpdateMailTemplateHandler` / `ResetMailTemplateHandler` / `PreviewMailTemplateQuery` | `GET /mail-templates`, `GET/PUT /mail-templates/{type}`, `POST …/reset`, `POST …/preview` | `list_mail_templates`, `get_mail_template`, `update_mail_template`, `reset_mail_template`, `preview_mail_template` | mail:read / mail:write |

`{type}` je první řetězcový parametr cesty (`Operation::$enumParams`) – ve schématu MCP i OpenAPI jako `enum`.
Heslo SMTP se nikdy nevrací (`MailSettingsDto::$hasPassword`). Filtr `list_invoices` má `sent`; `InvoiceDto` má
`sentAt`, `lockedAt`, `locked`.

## Bezpečnost

Adresy validuje `S::email()`, předmět je jednořádkový (vykreslení sloučí bílé znaky), příloha je jen PDF dokladu
z úložiště. HTML šablony jsou obsah firmy – v UI se zobrazují v `<iframe sandbox>`. Heslo SMTP je v DB jen
zašifrované klíčem aplikace; ztráta klíče (`make keys` znovu) znamená zadat hesla znovu (`mail.password_unreadable`).

Zkušební e-mail a odeslání náhledu šablony jdou jen na vlastní adresu (`OwnMailRecipients`: e-mail uživatele,
odesílatel nebo Reply-To firmy; token bez uživatele jen odesílatel / Reply-To), jinak `mail.recipient_not_own` (422)
– SMTP firmy přes API ani MCP nejde použít k rozesílání komukoli. Název přílohy a souboru PDF je z čísla dokladu
jen se znaky `[A-Za-z0-9._-]` (`InvoicePdfService::safeName`, importovaná čísla mohou obsahovat cokoli).

SMTP host zadává uživatel, proto ho `NetteSmtpMailer` před spojením přeloží a ověří `Infrastructure\Network\OutboundGuard`
(stejně jako stahování CIMD metadat, [mcp.md](mcp.md)): host v privátní nebo vyhrazené síti (loopback, RFC 1918,
link-local / cloud metadata …) skončí `MailSendFailed` s vysvětlením, výjimky jsou v `outbound.allowedNetworks`
(vývoj a E2E kvůli Mailpitu `config/dev.neon` / `config/e2e.neon`, Docker `OUTBOUND_ALLOWED_NETWORKS`, např. interní
relay). Spojení jde na ověřenou IP (žádný druhý překlad DNS), certifikát TLS se ověřuje proti zadanému názvu hostu.
