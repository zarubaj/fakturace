# Architektura

Tři adaptéry (web, REST API, MCP) nad jednou aplikační vrstvou; doména bez frameworku, infrastruktura
implementuje rozhraní domény a aplikace.

```
 Web UI (Presentation)    REST /api/v1 (Adapter/Api)    MCP /mcp (Adapter/Mcp)
          │                         │                            │
          │                  ApiOperations (registr operací: endpoint + tool + OpenAPI)
          ▼                         ▼                            ▼
                 Application – jedna třída na use case, TenantContext, DTO, Shape
                                    │
                 Model (doména) ◄── Infrastructure (Doctrine, mPDF, QR, OAuth, úložiště)
```

## Vrstvy (`app/`)

| Adresář | Obsah | Smí záviset na |
| --- | --- | --- |
| `Model/` | entity a doménové služby (`Document`, `DocumentCalculator`, `NumberFormat`, `NumberAllocator`…), rozhraní repository | PHP, brick/money, Doctrine atributy a kolekce |
| `Application/` | use cases (`*Handler`, `*Query`), DTO, vstupy (`Shape`), `TenantContext`, rozhraní `Transaction`, `AuditLog`, `PdfRenderer`, `QrPaymentImage`, `Mailer`, `SecretSealer`, `OAuthAdministration` | Model, nette/utils, nette/schema |
| `Infrastructure/` | Doctrine repository, čítače řad (DBAL + `FOR UPDATE`), listenery, mPDF, endroid QR, OAuth (league), úložiště, parsery bankovních výpisů, SMTP (nette/mail), konzole | vše |
| `Presentation/` | Nette presentery a Latte šablony webu, PDF šablony `Pdf/v<N>/` | Application, `Model\Shared` (výjimky) |
| `Adapter/` | REST (`Api/`), MCP (`Mcp/`), PSR-7 most (`Http/`) | Application, Infrastructure\OAuth (ověření tokenu) |

Pravidla hlídá PHPat v PHPStanu (`tests/Architecture/LayerRules.php`, `composer phpstan`):
doména nezná framework, aplikace nezná infrastrukturu ani adaptéry, adaptéry nepoužívají entity ani repository.

## Tok požadavku

1. Adaptér sestaví `TenantContext` (účet, uživatel, firma, kanál, OAuth klient a scopes):
   web ze session (`SecuredPresenter`), API a MCP z Bearer tokenu (`BearerAuthenticator`), firmu z cesty / argumentu.
2. Vstup jde do služby jako pole; služba ho validuje přes `Shape` (`InputValidator`, nette/schema) –
   stejná definice dává JSON Schema pro MCP a OpenAPI.
3. Služba ověří scope (`requireScope`), načte data jen v rámci tenantu (cizí id = `NotFound` → 404),
   v transakci (`Transaction::run`) zavolá doménu, zapíše audit log a vrátí DTO.
4. Adaptér DTO serializuje (HTML, JSON, MCP `structuredContent`); chyby překládá `ErrorMapper` / `ProblemMapper`.

## Chyby

| Výjimka | Web | REST | MCP |
| --- | --- | --- | --- |
| `ValidationFailed` (pole + kód) | chyby u polí formuláře | 422 `errors[]` | `isError` + problem |
| `NotFound` (i cizí tenant) | 404 | 404 | `isError` |
| `Forbidden` (chybí scope) | 403 | 403 | `isError` |
| `DocumentNotEditable`, jiné `DomainError` | flash / chyba formuláře | 409 | `isError` |

Kódy chyb jsou stabilní (`invoice.issue.no_items`), texty jsou v `lang/errors.cs.neon` a `lang/validation.cs.neon`.

## Zámek dokladu (neměnnost)

Obsah dokladu je neměnný, jakmile je doklad **zamčený**: odeslaný e-mailem, ručně označený jako odeslaný, převzatý
migrací, nebo stornovaný (`Document::isLocked()`). Vystavený nezamčený doklad jde upravit, číslo, řada a VS se
po vystavení nemění nikdy ([emaily.md](emaily.md), [ADR 0006](../adr/0006-zamek-dokladu-odeslanim.md)).

1. `Document::assertEditable()` ve všech mutacích obsahu (`assertDraft()` jen pro smazání a vystavení),
2. `DocumentImmutabilityListener` (Doctrine `preUpdate`/`preRemove`) – whitelist `Document::MutableAfterLock` u zamčeného,
   blacklist `Document::ImmutableAfterIssue` u vystaveného nezamčeného dokladu,
3. MySQL triggery `document_item_before_update/delete/insert` podle `locked_at` / storna (migrace).

`content_hash` = SHA-256 kanonického JSON (`Document::canonicalData()`), obnoví se při každé úpravě vystaveného
dokladu; ověření v detailu a `bin/console document:verify-integrity`. Poslední neodeslaná faktura řady bez plateb jde
smazat „měkce“ (`deleted_at`, číslo se vrátí do čítače – [ciselne-rady.md](ciselne-rady.md)); repository smazané
doklady nevrací.

## Rozšiřitelné body

- **Formáty bankovních výpisů**: rozhraní `Model\Bank\StatementParser`, implementace v `Infrastructure/BankStatement/`
  (zatím `AboStatementParser`), registr s autodetekcí `Application\Bank\BankStatementReader` – nový formát je
  jen nová služba v `services.neon` ([bankovni-vypisy.md](bankovni-vypisy.md)).
- **Formáty importu dokladů** (migrace): `Model\DocumentImport\DocumentSourceParser` (zatím `IsdocParser`) a obecné
  archivy `SourceArchive` (ZIP), registr `Application\DocumentImport\DocumentSourceReader`; směr importu (vydané /
  přijaté) řeší služba, ne parser ([import-dokladu.md](import-dokladu.md)).
- **Kurzy měn** (`Application\Currency\ExchangeRates`, implementace ČNB – [meny.md](meny.md)), **převod obrázků**
  příloh a loga (`Application\Upload\ImageConverter` + `UploadFormats`, Imagick / GD podle schopností serveru –
  [prijate-doklady.md](prijate-doklady.md#formáty-nahrávaných-souborů)), **read model financí** (`Application\Finance\FinanceReadModel`,
  DBAL – [prijmy-a-vydaje.md](prijmy-a-vydaje.md)).
- **PDF renderer** (`PdfRenderer`), **výpočetní strategie daní** (`Model\Tax\Rules`).
- **Odesílání e-mailů**: rozhraní `Application\Mail\Mailer` (implementace `Infrastructure\Mail\NetteSmtpMailer`,
  v testech `CollectingMailer`), šifrování hesla `Application\Mail\SecretSealer`, typy šablon `Model\Mail\MailTemplateType`
  ([emaily.md](emaily.md)).
- **Rejstřík subjektů** (`Application\Registry\BusinessRegistry`, implementace ARES – [ares.md](ares.md)),
  **TOTP** (`Application\Account\Totp`) a **WebAuthn** (`Application\Account\PasskeyCeremony`) –
  [zabezpeceni-prihlaseni.md](zabezpeceni-prihlaseni.md).

## Překlady

contributte/translation, slovníky `lang/<doména>.cs.neon` (`ui`, `pdf`, `errors`, `validation`, `mcp`).
Žádný text není natvrdo v šablonách – hlídá `tests/Unit/TranslationTest.phpt`.

## Frontend

Vite (`assets/app.ts`) → `www/build`, Nette Assets (`{asset 'app.ts'}`), Tailwind 4 (komponenty v
`assets/css/components.css`), Naja (snippety, AJAX formuláře), Alpine.js (dialogy, živý součet),
nette-forms (klientská validace, chyby u polí). Ikony Lucide jako inline SVG (`Presentation/UI/Icons.php`).
WYSIWYG editor HTML e-mailů Jodit (`assets/js/htmlEditor.ts`, dynamický import jen na stránkách s editorem).
