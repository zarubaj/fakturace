<?php

/**
 * Odesílání dokladů e-mailem: nastavení SMTP (heslo šifrované, nikdy v DTO), šablony (výchozí, úprava, validace symbolů,
 * reset), odeslání s PDF (CollectingMailer) → zámek, selhání SMTP → bez zámku, úprava vystaveného neodeslaného dokladu
 * (nové PDF a hash, číslo zůstává), odemknutí, obnovení dodavatele, storno šablona, REST (bez hesla, scopes),
 * duplicity (stejný e-mail v okně se neodešle, selhání SMTP otisk uvolní).
 */

declare(strict_types=1);

use App\Application\Contact\SaveContactHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\RefreshInvoiceSupplierHandler;
use App\Application\Invoice\UnlockInvoiceHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Company\UpdateCompanySettingsHandler;
use App\Application\Mail\GetMailSettingsQuery;
use App\Application\Mail\ListDocumentDeliveriesQuery;
use App\Application\Mail\ListMailTemplatesQuery;
use App\Application\Mail\Mailer;
use App\Application\Mail\MailSendFailed;
use App\Application\Mail\PrepareInvoiceEmailQuery;
use App\Application\Mail\PreviewMailTemplateQuery;
use App\Application\Mail\ResetMailTemplateHandler;
use App\Application\Mail\SendInvoiceEmailHandler;
use App\Application\Mail\SendTestEmailHandler;
use App\Application\Mail\UpdateMailSettingsHandler;
use App\Application\Mail\UpdateMailTemplateHandler;
use App\Application\Shared\ValidationFailed;
use App\Infrastructure\Mail\CollectingMailer;
use App\Model\Document\DocumentNotEditable;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Doctrine\DBAL\Connection;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant('Mailová s.r.o.');
$db = $s->get(Connection::class);
$mailer = $s->get(Mailer::class);
\assert($mailer instanceof CollectingMailer);
$storageDir = dirname(__DIR__) . '/temp/' . ((int) getenv(Tester\Environment::VariableThread)) . '/storage';

// ---- nová firma má odesílání vypnuté; vypnuté jde uložit nevyplněné, zapnuté vyžaduje server i odesílatele
Assert::false($s->get(GetMailSettingsQuery::class)->handle($ctx)->enabled);
$settings = $s->get(UpdateMailSettingsHandler::class)->handle($ctx, ['enabled' => false, 'smtpHost' => '', 'fromEmail' => '']);
Assert::same([true, false, false, ''], [$settings->configured, $settings->enabled, $settings->usable, $settings->smtpHost]);
$e = Assert::exception(fn() => $s->get(UpdateMailSettingsHandler::class)->handle($ctx, ['enabled' => true, 'smtpHost' => ' ']), ValidationFailed::class);
Assert::same([['smtpHost', 'required'], ['fromEmail', 'required']], array_map(static fn($x) => [$x->field, $x->code], $e->errors));

// ---- nastavení SMTP: heslo šifrované, v DTO jen příznak; prázdné heslo ponechá uložené
$settings = $s->get(UpdateMailSettingsHandler::class)->handle($ctx, [
	'smtpHost' => 'mailpit', 'smtpPort' => 1025, 'smtpEncryption' => 'none', 'smtpUsername' => 'jan', 'smtpPassword' => 'tajne-heslo',
	'fromEmail' => 'fakturace@example.invalid', 'fromName' => 'Mailová s.r.o.', 'bccSelf' => true,
]);
Assert::true($settings->hasPassword);
Assert::true($settings->usable);
Assert::notContains('tajne-heslo', json_encode($settings->toArray()));
$stored = (string) $db->fetchOne('SELECT smtp_password_encrypted FROM mail_settings WHERE company_id = ?', [$ctx->companyId()]);
Assert::notContains('tajne-heslo', $stored);
Assert::same('v1:', substr($stored, 0, 3));
$s->get(UpdateMailSettingsHandler::class)->handle($ctx, ['smtpHost' => 'mailpit', 'smtpEncryption' => 'none', 'fromEmail' => 'fakturace@example.invalid', 'bccSelf' => true]);
Assert::same($stored, $db->fetchOne('SELECT smtp_password_encrypted FROM mail_settings WHERE company_id = ?', [$ctx->companyId()]));
Assert::true($s->get(GetMailSettingsQuery::class)->handle($ctx)->hasPassword);

// zkušební e-mail jde přes SMTP firmy (rozšifrované heslo) a uloží výsledek; jen na vlastní adresu
$userEmail = (string) $s->get(App\Application\Account\AccountQuery::class)->user((int) $ctx->userId)['email'];
$e = Assert::exception(fn() => $s->get(SendTestEmailHandler::class)->handle($ctx, ['to' => 'cizi@example.invalid']), ValidationFailed::class);
Assert::same('mail.recipient_not_own', $e->errors[0]->code);
Assert::count(0, $mailer->sent);
$test = $s->get(SendTestEmailHandler::class)->handle($ctx, ['to' => strtoupper($userEmail)]);
Assert::true($test->ok);
Assert::same('tajne-heslo', $mailer->sent[0]['smtp']->password);
Assert::same([strtoupper($userEmail)], $mailer->last()->to);
Assert::true($s->get(GetMailSettingsQuery::class)->handle($ctx)->lastTestOk);

// ---- šablony: výchozí (faktury, výzvy k úhradě, opravný doklad), úprava, neznámý symbol, reset
$templates = $s->get(ListMailTemplatesQuery::class)->handle($ctx);
Assert::same(['invoice_issued', 'invoice_paid', 'payment_reminder', 'invoice_cancelled', 'proforma_issued', 'proforma_reminder', 'proforma_cancelled', 'invoice_from_proforma', 'correction_issued'],
	array_column(array_map(fn($t) => $t->toArray(), $templates), 'type'));
Assert::exception(
	fn() => $s->get(UpdateMailTemplateHandler::class)->handle($ctx, 'invoice_issued', ['subject' => 'x', 'bodyHtml' => '{{invoice.nope}}']),
	ValidationFailed::class,
);
$updated = $s->get(UpdateMailTemplateHandler::class)->handle($ctx, 'invoice_issued', [
	'subject' => 'Faktura {{invoice.number}} od {{supplier.name}}', 'bodyHtml' => '<p>Dobrý den {{customer.name}}, částka {{invoice.total}}.</p>{{items}}',
]);
Assert::false($updated->isDefault);
Assert::same('Faktura {{invoice.number}} od {{supplier.name}}', $s->get(ListMailTemplatesQuery::class)->get($ctx, 'invoice_issued')->subject);
Assert::exception(fn() => $s->get(ListMailTemplatesQuery::class)->get($ctx, 'neznamy'), NotFound::class);
// náhled u firmy bez faktur = ukázková data
$preview = $s->get(PreviewMailTemplateQuery::class)->handle($ctx, 'invoice_issued');
Assert::contains('od Mailová s.r.o.', $preview->subject);
Assert::contains('Ukázkový odběratel', $preview->bodyHtml);

// ---- kontakt s fakturačními e-maily, vystavená faktura
$contactId = $s->get(SaveContactHandler::class)->handle($ctx, null, [
	'name' => 'Odběratel a.s.', 'email' => 'info@odberatel.example', 'billingEmails' => ['Ucetni@odberatel.example', 'sef@odberatel.example'],
])->id;
Assert::same(['ucetni@odberatel.example', 'sef@odberatel.example'], $s->get(App\Application\Contact\ListContactsQuery::class)->get($ctx, $contactId)->billingEmails);
$invoice = $s->issued($ctx, ['contactId' => $contactId]);
Assert::null($invoice->sentAt);
Assert::false($invoice->locked);
$draft = $s->get(PrepareInvoiceEmailQuery::class)->handle($ctx, $invoice->id);
Assert::same('invoice_issued', $draft->templateType);
Assert::same(['ucetni@odberatel.example', 'sef@odberatel.example'], $draft->to);
Assert::same(['invoice_issued', 'invoice_paid', 'payment_reminder'], $draft->allowedTemplates);
Assert::same("Faktura {$invoice->number} od Mailová s.r.o.", $draft->subject);
Assert::true($draft->mailUsable);
Assert::exception(fn() => $s->get(PrepareInvoiceEmailQuery::class)->handle($ctx, $s->draft($ctx)->id), DomainError::class, 'invoice.send.not_issued');

// ---- odeslání: PDF v příloze, bcc sobě, záznam, zámek, audit
$mailer->sent = [];
$delivery = $s->get(SendInvoiceEmailHandler::class)->handle($ctx, $invoice->id, ['cc' => ['kopie@odberatel.example']]);
Assert::same('sent', $delivery->status);
Assert::same('email', $delivery->method);
Assert::same(['ucetni@odberatel.example', 'sef@odberatel.example'], $delivery->recipients);
Assert::same(['kopie@odberatel.example'], $delivery->cc);
Assert::same(['fakturace@example.invalid'], $delivery->bcc);
Assert::same("faktura-{$invoice->number}.pdf", $delivery->attachmentFilename);
$message = $mailer->last();
Assert::same('fakturace@example.invalid', $message->fromEmail);
Assert::count(1, $message->attachments); // vlastní šablona bez {{qr}} → jen PDF
Assert::same('%PDF', substr($message->attachments[0]->content, 0, 4));
Assert::contains("Faktura {$invoice->number} od Mailová s.r.o.", $message->subject);
Assert::contains('Odběratel a.s.', $message->html);
Assert::contains('Odběratel a.s.', $message->text);
$sent = $s->get(GetInvoiceQuery::class)->handle($ctx, $invoice->id);
Assert::notNull($sent->sentAt);
Assert::true($sent->locked);
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $invoice->id, ['items' => []]), DocumentNotEditable::class, 'invoice.edit.locked');
Assert::exception(fn() => $s->get(RefreshInvoiceSupplierHandler::class)->handle($ctx, $invoice->id), DocumentNotEditable::class);
Assert::same(1, (int) $db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE entity_id = ? AND action = 'document.email_sent'", [$invoice->id]));

// ---- QR platba ve výchozí šabloně upomínky: vložený obrázek (cid) + PDF; otisk v historii s data URI
$reminder = $s->get(SendInvoiceEmailHandler::class)->handle($ctx, $invoice->id, ['templateType' => 'payment_reminder']);
$withQr = $mailer->last();
$inline = array_values(array_filter($withQr->attachments, fn($a) => $a->contentId !== null));
Assert::count(1, $inline);
Assert::same('qr-platba', $inline[0]->contentId);
Assert::same("\x89PNG", substr($inline[0]->content, 0, 4));
Assert::contains('src="cid:qr-platba"', $withQr->html);
Assert::contains('QR platba: SPD*1.0*ACC:CZ', $withQr->text);
Assert::contains('data:image/png;base64,', (string) $s->get(ListDocumentDeliveriesQuery::class)->get($ctx, $invoice->id, $reminder->id)->bodyHtml);

// ---- náhled šablony na e-mail (bez přílohy, bez záznamu u dokladu)
$previewSent = $s->get(App\Application\Mail\SendMailTemplatePreviewHandler::class)->handle($ctx, 'invoice_paid', ['to' => $userEmail, 'subject' => 'Test {{invoice.number}}']);
Assert::true($previewSent->ok);
Assert::same('[Náhled] Test ' . $invoice->number, $mailer->last()->subject);
Assert::same([$userEmail], $mailer->last()->to);
Assert::count(2, $s->get(ListDocumentDeliveriesQuery::class)->handle($ctx, $invoice->id));

// ---- selhání SMTP: záznam failed, doklad nezamčený, 502
$second = $s->issued($ctx, ['contactId' => $contactId]);
$mailer->failWith = '535 Authentication failed';
Assert::exception(fn() => $s->get(SendInvoiceEmailHandler::class)->handle($ctx, $second->id), MailSendFailed::class);
$mailer->failWith = null;
$deliveries = $s->get(ListDocumentDeliveriesQuery::class)->handle($ctx, $second->id);
Assert::count(1, $deliveries);
Assert::same('failed', $deliveries[0]->status);
Assert::contains('535', (string) $deliveries[0]->error);
Assert::false($s->get(GetInvoiceQuery::class)->handle($ctx, $second->id)->locked);

// ---- úprava vystaveného neodeslaného dokladu: nové PDF (starý soubor zůstává), nový hash, číslo stejné; dodavatel beze změny
$s->get(UpdateCompanySettingsHandler::class)->handle($ctx, ['name' => 'Přejmenovaná s.r.o.', 'registryText' => 'Jiný text']);
$before = $s->get(GetInvoiceQuery::class)->handle($ctx, $second->id);
$oldPdfPath = (string) $db->fetchOne('SELECT path FROM stored_file WHERE id = ?', [$before->pdfFileId]);
$edited = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $second->id, [
	'contactId' => $contactId, 'issueDate' => $before->issueDate, 'dueDate' => $before->dueDate,
	'items' => [['name' => 'Opraveno', 'quantity' => '2', 'unit' => 'h', 'unitPrice' => '1500.00']],
]);
Assert::same($before->number, $edited->number);
Assert::same($before->variableSymbol, $edited->variableSymbol);
Assert::same('3000.00', $edited->total);
Assert::notSame($before->contentHash, $edited->contentHash);
Assert::notSame($before->pdfFileId, $edited->pdfFileId);
Assert::same('Mailová s.r.o.', $edited->supplier->party->name); // snapshot dodavatele se při úpravě neobnovuje
Assert::true(is_file($storageDir . '/' . $oldPdfPath));
Assert::true($s->get(GetInvoiceQuery::class)->verifyIntegrity($ctx, $second->id));
Assert::same("faktura-{$edited->number}.pdf", $s->get(App\Application\Pdf\GetInvoicePdfQuery::class)->handle($ctx, $second->id)->filename);
Assert::same(1, (int) $db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE entity_id = ? AND action = 'document.issued_updated'", [$second->id]));
// datum vystavení mimo období řady
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $second->id, [
	'contactId' => $contactId, 'issueDate' => '2025-12-31', 'dueDate' => '2026-01-10', 'items' => [['name' => 'X', 'unitPrice' => '1']],
]), DomainError::class, 'invoice.edit.issue_date_period');
// obnovení dodavatele na výslovnou akci
$refreshed = $s->get(RefreshInvoiceSupplierHandler::class)->handle($ctx, $second->id);
Assert::same('Přejmenovaná s.r.o.', $refreshed->supplier->party->name);
Assert::notSame($edited->pdfFileId, $refreshed->pdfFileId);

// ---- ruční označení, odemknutí, znovu zamknutí
$marked = $s->get(MarkInvoiceSentHandler::class)->handle($ctx, $second->id, ['sentAt' => '2026-03-01', 'note' => 'posláno poštou']);
Assert::true($marked->locked);
Assert::notNull($marked->sentAt);
Assert::exception(fn() => $s->get(MarkInvoiceSentHandler::class)->handle($ctx, $second->id, ['sentAt' => '2020-01-01']), DomainError::class, 'invoice.send.before_issue');
$unlocked = $s->get(UnlockInvoiceHandler::class)->handle($ctx, $second->id, 'překlep v názvu');
Assert::false($unlocked->locked);
Assert::same($marked->sentAt, $unlocked->sentAt); // historie odeslání zůstává
Assert::same(1, (int) $db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE entity_id = ? AND action = 'document.unlocked'", [$second->id]));
Assert::exception(fn() => $s->get(UnlockInvoiceHandler::class)->handle($ctx, $second->id), DomainError::class, 'invoice.unlock.not_locked');
$s->get(UpdateInvoiceHandler::class)->handle($ctx, $second->id, [
	'contactId' => $contactId, 'issueDate' => $before->issueDate, 'dueDate' => $before->dueDate, 'items' => [['name' => 'Opraveno podruhé', 'unitPrice' => '100.00']],
]);
$s->get(SendInvoiceEmailHandler::class)->handle($ctx, $second->id, ['to' => ['jiny@odberatel.example'], 'attachPdf' => false]);
Assert::count(0, $mailer->last()->attachments);
Assert::true($s->get(GetInvoiceQuery::class)->handle($ctx, $second->id)->locked);
$history = $s->get(ListDocumentDeliveriesQuery::class)->handle($ctx, $second->id);
Assert::same(['email', 'manual', 'email'], array_column(array_map(fn($d) => $d->toArray(), $history), 'method'));
Assert::same(['sent', 'sent', 'failed'], array_column(array_map(fn($d) => $d->toArray(), $history), 'status'));
$detail = $s->get(ListDocumentDeliveriesQuery::class)->get($ctx, $second->id, $history[0]->id);
Assert::contains('Opraveno podruhé', (string) $detail->bodyHtml);
Assert::null($history[0]->bodyHtml); // seznam bez těla

// ---- storno: výchozí šablona storna, jiná šablona odmítnuta
$third = $s->issued($ctx, ['contactId' => $contactId]);
$s->get(CancelInvoiceHandler::class)->handle($ctx, $third->id, 'omyl');
Assert::same('invoice_cancelled', $s->get(PrepareInvoiceEmailQuery::class)->handle($ctx, $third->id)->templateType);
Assert::exception(fn() => $s->get(SendInvoiceEmailHandler::class)->handle($ctx, $third->id, ['templateType' => 'invoice_issued']), DomainError::class, 'invoice.send.template_not_allowed');
$cancelMail = $s->get(SendInvoiceEmailHandler::class)->handle($ctx, $third->id);
Assert::same('invoice_cancelled', $cancelMail->templateType);
Assert::null($cancelMail->attachmentFilename);
Assert::contains('omyl', $mailer->last()->text);

// ---- firma bez SMTP, cizí tenant
$other = $s->newTenant('Bez SMTP');
$otherInvoice = $s->issued($other);
Assert::false($s->get(PrepareInvoiceEmailQuery::class)->handle($other, $otherInvoice->id)->mailUsable);
Assert::exception(fn() => $s->get(SendInvoiceEmailHandler::class)->handle($other, $otherInvoice->id, ['to' => ['a@b.example']]), DomainError::class, 'mail.not_configured');
Assert::exception(fn() => $s->get(ListDocumentDeliveriesQuery::class)->handle($other, $second->id), NotFound::class);
Assert::exception(fn() => $s->get(UnlockInvoiceHandler::class)->handle($other, $second->id), NotFound::class);
// reset šablony → výchozí
Assert::true($s->get(ResetMailTemplateHandler::class)->handle($ctx, 'invoice_issued')->isDefault);

// ---- REST: heslo se nevrací, scopes mail:*, filtr odeslání
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$c = $ctx->companyId();
$token = $oauth->clientCredentialsToken($ctx);
$rest = $http->rest('GET', "/companies/$c/mail-settings", $token);
Assert::same(200, $rest['status']);
Assert::true($rest['json']['hasPassword']);
Assert::false(array_key_exists('smtpPassword', $rest['json']));
Assert::notContains('tajne-heslo', $rest['body']);
Assert::same(200, $http->rest('GET', "/companies/$c/mail-templates/invoice_paid", $token)['status']);
Assert::same(404, $http->rest('GET', "/companies/$c/mail-templates/nope", $token)['status']);
Assert::count(3, $http->rest('GET', "/companies/$c/invoices?sent=true", $token)['json']['items']); // první, druhá, stornovaná třetí
Assert::count(0, $http->rest('GET', "/companies/$c/invoices?sent=false", $token)['json']['items']);
$limited = $oauth->clientCredentialsToken($ctx, ['invoices:read', 'invoices:write']);
Assert::same(403, $http->rest('POST', "/companies/$c/invoices/{$second->id}/unlock", $limited, [])['status']);
Assert::same(403, $http->rest('GET', "/companies/$c/mail-settings", $limited)['status']);
$fourth = $s->issued($ctx, ['contactId' => $contactId]);
$mailer->failWith = 'down';
$failed = $http->rest('POST', "/companies/$c/invoices/{$fourth->id}/emails", $token, []);
$mailer->failWith = null;
Assert::same(502, $failed['status']);
Assert::same('mail.send_failed', $failed['json']['code']);
$ok = $http->rest('POST', "/companies/$c/invoices/{$fourth->id}/emails", $token, ['to' => ['x@odberatel.example']], ['Idempotency-Key' => 'mail-1']);
Assert::same(201, $ok['status'], $ok['body']);
Assert::same('sent', $ok['json']['status']);
Assert::same(201, $http->rest('POST', "/companies/$c/invoices/{$fourth->id}/emails", $token, ['to' => ['x@odberatel.example']], ['Idempotency-Key' => 'mail-1'])['status']);
Assert::count(1, array_filter($mailer->sent, fn(array $m) => $m['message']->to === ['x@odberatel.example'])); // replay nic neposlal

// ---- duplicita: stejný e-mail (SMTP, adresy, předmět, těla, přílohy) se do 60 min znovu neodešle
$fifth = $s->issued($ctx, ['contactId' => $contactId]);
$send = fn(array $input = []) => $s->get(SendInvoiceEmailHandler::class)->handle($ctx, $fifth->id, $input + ['to' => ['dup@odberatel.example']]);
$sentToDup = fn() => count(array_filter($mailer->sent, fn(array $m) => $m['message']->to === ['dup@odberatel.example']));
// selhání SMTP otisk uvolní – opakování hned projde
$mailer->failWith = 'down';
Assert::exception(fn() => $send(), MailSendFailed::class);
$mailer->failWith = null;
$send();
Assert::same(1, $sentToDup());
$e = Assert::exception(fn() => $send(), DomainError::class, 'mail.duplicate');
Assert::same(60, $e->params['wait']);
Assert::same(1, $sentToDup());
Assert::same(['sent', 'failed'], array_column(array_map(fn($d) => $d->toArray(), $s->get(ListDocumentDeliveriesQuery::class)->handle($ctx, $fifth->id)), 'status'));
Assert::same(1, (int) $db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE entity_id = ? AND action = 'document.email_duplicate'", [$fifth->id]));
// REST: 409 mail.duplicate
$dup = $http->rest('POST', "/companies/$c/invoices/{$fifth->id}/emails", $token, ['to' => ['dup@odberatel.example']]);
Assert::same(409, $dup['status']);
Assert::same('mail.duplicate', $dup['json']['code']);
// jiný příjemce nebo obsah = jiná zpráva
$send(['cc' => ['kopie@odberatel.example']]);
$send(['subject' => 'Jiný předmět']);
Assert::same(3, $sentToDup());
// po uplynutí okna znovu
$s->clock()->set($s->clock()->now()->modify('+61 minutes'));
$send();
Assert::same(4, $sentToDup());
// zkušební e-mail: stejná adresa a SMTP v okně jen jednou (adresa odesílatele firmy je „vlastní“)
$s->get(SendTestEmailHandler::class)->handle($ctx, ['to' => 'fakturace@example.invalid']);
Assert::exception(fn() => $s->get(SendTestEmailHandler::class)->handle($ctx, ['to' => 'fakturace@example.invalid']), DomainError::class, 'mail.duplicate');
Assert::count(1, array_filter($mailer->sent, fn(array $m) => $m['message']->to === ['fakturace@example.invalid']));
// token bez uživatele (client_credentials): jen odesílatel / Reply-To firmy
$machine = $oauth->clientCredentialsToken($ctx, ['mail:write']);
$foreign = $http->rest('POST', "/companies/$c/mail-settings/test", $machine, ['to' => $userEmail]);
Assert::same(422, $foreign['status'], $foreign['body']);
// otisk: pořadí a velikost písmen adres nehraje roli, příloha ano
$smtp = new App\Application\Mail\SmtpConnection('smtp.example', 587, App\Model\Mail\SmtpEncryption::Tls, 'u', 'p');
$msg = fn(array $to, string $pdf = 'A') => new App\Application\Mail\MailMessage('a@b.cz', 'A', $to, [], [], null, 'S', '<p>x</p>', 'x', [new App\Application\Mail\MailAttachment('f.pdf', $pdf, 'application/pdf')]);
$fp = [App\Application\Mail\MailDeduplicator::class, 'fingerprint'];
Assert::same($fp($smtp, $msg(['x@a.cz', 'Y@a.cz'])), $fp($smtp, $msg(['y@a.cz', 'x@a.cz'])));
Assert::notSame($fp($smtp, $msg(['x@a.cz'])), $fp($smtp, $msg(['x@a.cz'], 'B')));
