<?php

/**
 * E-maily výzev k úhradě: šablony podle typu a stavu dokladu (výzva: vystavení,
 * připomínka po splatnosti, zrušení; faktura z výzvy: poděkování za úhradu), upozornění, jaký doklad po úhradě přijde
 * (neplátce / plátce), období plnění, příloha vyzva-k-uhrade-<číslo>.pdf, odeslání výzvu zamkne; automatické odeslání
 * faktury po úhradě výzvy až po commitu, bez SMTP neodejde (zůstane k hromadnému odeslání), limit na akci; REST.
 */

declare(strict_types=1);

use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\SaveProformaSettingsHandler;
use App\Application\Mail\ListMailTemplatesQuery;
use App\Application\Mail\Mailer;
use App\Application\Mail\PrepareInvoiceEmailQuery;
use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Mail\SendInvoiceEmailHandler;
use App\Application\Mail\UpdateMailSettingsHandler;
use App\Infrastructure\Mail\CollectingMailer;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-20 10:00:00');
$ctx = $s->newTenant('Jana Mailová');
$account = $s->bankAccount($ctx);
$request = IssuedDocumentKind::PaymentRequest;
$mailer = $s->get(Mailer::class);
\assert($mailer instanceof CollectingMailer);
$prepare = $s->get(PrepareInvoiceEmailQuery::class);
$send = $s->get(SendInvoiceEmailHandler::class);
$pay = static fn(int $id, string $amount) => $s->get(RecordPaymentHandler::class)
	->handle($ctx, $id, ['amount' => $amount, 'paidOn' => '2026-03-20', 'bankAccountId' => $account], $request);
$customer = ['name' => 'Předplatitel s.r.o.', 'city' => 'Brno', 'email' => 'predplatitel@example.invalid'];

// šablony výzev jsou mezi šablonami firmy (výchozí texty)
$types = array_map(static fn($t) => $t->type, $s->get(ListMailTemplatesQuery::class)->handle($ctx));
foreach (['proforma_issued', 'proforma_reminder', 'proforma_cancelled', 'invoice_from_proforma'] as $type) {
	Assert::contains($type, $types);
}

// bez SMTP: automaticky vystavená faktura se neodešle, zůstane k hromadnému odeslání
$s->get(SaveProformaSettingsHandler::class)->handle($ctx, ['autoInvoice' => true, 'autoSendInvoice' => true]);
$noSmtp = $s->issuedPaymentRequest($ctx, ['customer' => $customer]);
$noSmtpInvoice = (int) $pay($noSmtp->id, '3000.00')->relatedDocumentId;
Assert::same([], $mailer->sent);
Assert::null($s->get(GetInvoiceQuery::class)->handle($ctx, $noSmtpInvoice)->sentAt);
Assert::same(1, $s->get(ProformaInvoiceMailService::class)->countPending($ctx));

$s->get(UpdateMailSettingsHandler::class)->handle($ctx, ['smtpHost' => 'mailpit', 'smtpPort' => 1025, 'smtpEncryption' => 'none',
	'fromEmail' => 'fakturace@example.invalid', 'fromName' => 'Jana Mailová']);

// dialog výzvy: šablony výzvy, výchozí „vystavení“, upozornění na fakturu po úhradě, období
$proforma = $s->issuedPaymentRequest($ctx, ['customer' => $customer, 'periodFrom' => '2026-04-01', 'periodTo' => '2026-04-30']);
$draft = $prepare->handle($ctx, $proforma->id, [], $request);
Assert::same(['proforma_issued', ['proforma_issued', 'proforma_reminder']], [$draft->templateType, $draft->allowedTemplates]);
Assert::same(['predplatitel@example.invalid'], $draft->to);
Assert::same("Výzva k úhradě {$proforma->number} – Jana Mailová", $draft->subject);
Assert::contains('Po připsání platby vám zašleme fakturu.', $draft->bodyText);
Assert::contains('za období 1. 4. 2026 – 30. 4. 2026', $draft->bodyText);
// šablona faktury k výzvě nepatří a naopak
Assert::exception(static fn() => $prepare->handle($ctx, $proforma->id, ['templateType' => 'invoice_issued'], $request), DomainError::class, 'invoice.send.template_not_allowed');
$invoice = $s->issued($ctx, ['customer' => $customer]);
Assert::notContains('proforma_issued', $prepare->handle($ctx, $invoice->id)->allowedTemplates);
Assert::notContains('invoice_from_proforma', $prepare->handle($ctx, $invoice->id)->allowedTemplates);

// odeslání výzvy: příloha vyzva-k-uhrade, zámek
$delivery = $send->handle($ctx, $proforma->id, [], $request);
Assert::same('vyzva-k-uhrade-' . $proforma->number . '.pdf', $delivery->attachmentFilename);
Assert::same('vyzva-k-uhrade-' . $proforma->number . '.pdf', $mailer->last()->attachments[array_key_last($mailer->last()->attachments)]->filename);
Assert::true($s->get(GetInvoiceQuery::class)->handle($ctx, $proforma->id, $request)->locked);

// po splatnosti připomínka, zrušená výzva šablonu zrušení
$s->clock()->set('2026-04-20 10:00:00');
Assert::same('proforma_reminder', $prepare->handle($ctx, $proforma->id, [], $request)->templateType);
$toCancel = $s->issuedPaymentRequest($ctx, ['customer' => $customer]);
$s->get(CancelInvoiceHandler::class)->handle($ctx, $toCancel->id, '', $request);
$cancelDraft = $prepare->handle($ctx, $toCancel->id, [], $request);
Assert::same(['proforma_cancelled', ['proforma_cancelled']], [$cancelDraft->templateType, $cancelDraft->allowedTemplates]);
Assert::contains('Výzvu prosím neplaťte.', $cancelDraft->bodyText);

// plátce DPH: upozornění na daňový doklad
$s->vatPayerSince($ctx, '2026-01-01');
$payer = $s->issuedPaymentRequest($ctx, ['customer' => $customer]);
Assert::contains('Po připsání platby vám zašleme fakturu – daňový doklad.', $prepare->handle($ctx, $payer->id, [], $request)->bodyText);

// automatické odeslání faktury po úhradě výzvy (po commitu): šablona „faktura po úhradě výzvy“, faktura zamčená
$before = count($mailer->sent);
$settled = $pay($payer->id, '3630.00');
Assert::count($before + 1, $mailer->sent);
$sentInvoice = $s->get(GetInvoiceQuery::class)->handle($ctx, (int) $settled->relatedDocumentId);
Assert::true($sentInvoice->locked);
Assert::same("Faktura – daňový doklad {$sentInvoice->number} k výzvě {$payer->number} – Jana Mailová", $mailer->last()->subject);
Assert::contains('děkujeme za úhradu výzvy k úhradě ' . $payer->number, $mailer->last()->text);
Assert::same('faktura-' . $sentInvoice->number . '.pdf', $mailer->last()->attachments[array_key_last($mailer->last()->attachments)]->filename);
Assert::same('invoice_from_proforma', $prepare->handle($ctx, $sentInvoice->id)->templateType);

// spárování z banky: faktury se odešlou po commitu importu, nejvýše PerAction na jednu akci
$ids = [];
for ($i = 0; $i < ProformaInvoiceMailService::PerAction + 2; $i++) {
	$p = $s->issuedPaymentRequest($ctx, ['customer' => $customer, 'items' => [['name' => "Licence $i", 'unitPrice' => (string) (100 + $i), 'vatRate' => 'none']]]);
	$s->bankTransaction($ctx, $account, '2026-04-20', (100 + $i) . '.00', $p->variableSymbol);
	$ids[] = $p->id;
}
$before = count($mailer->sent);
Assert::same(ProformaInvoiceMailService::PerAction + 2, $s->get(MatchBankTransactionsHandler::class)->handle($ctx)->matchedCount);
Assert::count($before + ProformaInvoiceMailService::PerAction, $mailer->sent);
// zbytek (a faktura z doby bez SMTP) hromadně
Assert::same(3, $s->get(ProformaInvoiceMailService::class)->countPending($ctx));
Assert::same(3, $s->get(ProformaInvoiceMailService::class)->sendPending($ctx));
Assert::same(0, $s->get(ProformaInvoiceMailService::class)->countPending($ctx));
Assert::notNull($s->get(GetInvoiceQuery::class)->handle($ctx, $noSmtpInvoice)->sentAt);

// selhání SMTP: faktura vznikne a platba zůstane, e-mail je v historii jako neúspěšný
$mailer->failWith = 'SMTP nedostupné';
$failing = $s->issuedPaymentRequest($ctx, ['customer' => $customer]);
$failedInvoice = $s->get(GetInvoiceQuery::class)->handle($ctx, (int) $pay($failing->id, '3630.00')->relatedDocumentId);
Assert::same(['paid', null], [$failedInvoice->paymentStatus, $failedInvoice->sentAt]);
$mailer->failWith = null;

// REST: dialog a odeslání výzvy
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$base = "/companies/{$ctx->companyId()}/payment-requests";
$restProforma = $s->issuedPaymentRequest($ctx, ['customer' => $customer]);
$restDraft = $http->rest('GET', "$base/{$restProforma->id}/emails/draft", $token);
Assert::same(200, $restDraft['status'], $restDraft['body']);
Assert::same('proforma_issued', $restDraft['json']['templateType']);
$restSent = $http->rest('POST', "$base/{$restProforma->id}/emails", $token, [], ['Idempotency-Key' => 'pr-mail-1']);
Assert::same(201, $restSent['status'], $restSent['body']);
Assert::same(1, count($http->rest('GET', "$base/{$restProforma->id}/deliveries", $token)['json']));
