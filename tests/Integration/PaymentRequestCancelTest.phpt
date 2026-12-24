<?php

/**
 * Zrušení a smazání výzvy k úhradě: zrušení bez opravného dokladu s nepovinným
 * důvodem (faktura dál vyžaduje důvod storna), číslo zůstává, PDF s razítkem ZRUŠENO bez zásahu do archivu, zrušená
 * výzva je neměnná; smazání jen poslední neodeslané výzvy řady bez čekající platby na její VS, odeslanou jen zrušit;
 * REST cancel_payment_request.
 */

declare(strict_types=1);

use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\DeleteInvoiceHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 09:00:00');
$ctx = $s->newTenant('Jana Rušící');
$request = IssuedDocumentKind::PaymentRequest;
$cancel = $s->get(CancelInvoiceHandler::class);
$delete = $s->get(DeleteInvoiceHandler::class);

// zrušení bez důvodu: stav cancelled, číslo zůstává, audit proforma.cancelled
$first = $s->issuedPaymentRequest($ctx);
$archived = $s->get(GetInvoicePdfQuery::class)->handle($ctx, $first->id, $request)->content;
Assert::notContains('/ca 0.12', $archived);
$cancelled = $cancel->handle($ctx, $first->id, '', $request);
Assert::same(['cancelled', '2631000001', null], [$cancelled->status, $cancelled->number, $cancelled->cancelledReason === '' ? null : $cancelled->cancelledReason]);
Assert::contains('proforma.cancelled', array_map(static fn($e) => $e->action, $s->get(GetInvoiceQuery::class)->audit($ctx, $first->id, $request)));
// PDF zrušené výzvy má razítko (průhledná vrstva vodoznaku), archivovaný soubor zůstal beze změny
$stamped = $s->get(GetInvoicePdfQuery::class)->handle($ctx, $first->id, $request);
Assert::same('vyzva-k-uhrade-2631000001.pdf', $stamped->filename);
Assert::contains('/ca 0.12', $stamped->content);
// zrušená výzva je neměnná, nejde zrušit znovu ani smazat
Assert::exception(static fn() => $cancel->handle($ctx, $first->id, 'znovu', $request), DomainError::class, 'proforma.cancel.not_issued');
Assert::exception(static fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $first->id, ['customer' => ['name' => 'X'], 'items' => [['name' => 'X', 'unitPrice' => '1']]], $request), DomainError::class);
Assert::exception(static fn() => $delete->handle($ctx, $first->id, $request), DomainError::class);
// faktura dál vyžaduje důvod storna
$invoice = $s->issued($ctx);
$e = Assert::exception(static fn() => $cancel->handle($ctx, $invoice->id, ' '), ValidationFailed::class);
Assert::same('reason', $e->errors[0]->field);

// smazání: jen poslední výzva řady (číslo se vrátí), předposlední ne
$second = $s->issuedPaymentRequest($ctx);
$third = $s->issuedPaymentRequest($ctx);
Assert::same(['2631000002', '2631000003'], [$second->number, $third->number]);
Assert::exception(static fn() => $delete->handle($ctx, $second->id, $request), DomainError::class, 'invoice.delete.not_last');
$delete->handle($ctx, $third->id, $request);
Assert::exception(static fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $third->id, $request), NotFound::class);
Assert::same('2631000003', $s->issuedPaymentRequest($ctx)->number);
$fourth = $s->get(GetInvoiceQuery::class)->handle($ctx, $s->issuedPaymentRequest($ctx)->id, $request);
Assert::same('2631000004', $fourth->number);

// na VS výzvy čeká nespárovaná příchozí platba → smazat nejde (uvolněný VS by ji přisoudil jinému dokladu)
$s->bankTransaction($ctx, $s->bankAccount($ctx), '2026-03-11', '3000.00', '2631000004');
Assert::exception(static fn() => $delete->handle($ctx, $fourth->id, $request), DomainError::class, 'proforma.delete.pending_transaction');
// zrušit jde
Assert::same('cancelled', $cancel->handle($ctx, $fourth->id, 'odběratel nezaplatí', $request)->status);

// odeslanou výzvu jde jen zrušit, ne smazat (ani po odemknutí)
$sent = $s->issuedPaymentRequest($ctx);
$s->get(MarkInvoiceSentHandler::class)->handle($ctx, $sent->id, ['sentAt' => '2026-03-10'], $request);
$s->get(App\Application\Invoice\UnlockInvoiceHandler::class)->handle($ctx, $sent->id, 'oprava', $request);
Assert::exception(static fn() => $delete->handle($ctx, $sent->id, $request), DomainError::class, 'proforma.delete.sent');

// REST: zrušení bez důvodu, faktura přes operaci výzev není vidět
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$base = "/companies/{$ctx->companyId()}/payment-requests";
$rest = $http->rest('POST', "$base/{$sent->id}/cancel", $token, []);
Assert::same(200, $rest['status'], $rest['body']);
Assert::same('cancelled', $rest['json']['status']);
Assert::same(404, $http->rest('POST', "$base/{$invoice->id}/cancel", $token, [])['status']);
