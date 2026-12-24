<?php

/**
 * Úhrada výzvy k úhradě a faktura z ní:
 * úplná ruční úhrada → faktura automaticky (aktuální údaje kontaktu, výchozí řada faktur, datum vystavení dnes,
 * VS z výzvy, platby převedené s původním datem, příjem jen jednou), vyřízená výzva neměnná; částečná úhrada bez
 * faktury → ruční faktura na celou částku, doplatek na VS výzvy se spáruje s fakturou; spárování z banky → faktura;
 * storno faktury vrátí platby na výzvu a jde vystavit znovu; vypnutý automat; jiné IČO kontaktu; plátce DPH
 * (DUZP = datum úhrady, před úhradou konec období); REST.
 */

declare(strict_types=1);

use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Finance\CashJournalQuery;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\IssueInvoiceFromProformaHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\SaveProformaSettingsHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-20 10:00:00');
$ctx = $s->newTenant('Jana Předplatná');
$account = $s->bankAccount($ctx);
$request = IssuedDocumentKind::PaymentRequest;
$pay = static fn(int $id, string $amount, string $paidOn) => $s->get(RecordPaymentHandler::class)
	->handle($ctx, $id, ['amount' => $amount, 'paidOn' => $paidOn, 'bankAccountId' => $account], $request);
$get = static fn(int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice) => $s->get(GetInvoiceQuery::class)->handle($ctx, $id, $kind);
$contacts = $s->get(SaveContactHandler::class);
$contactId = $contacts->handle($ctx, null, ['name' => 'Předplatitel s.r.o.', 'ico' => '87654321', 'street' => 'Stará 1', 'city' => 'Brno'])->id;

// --- úplná ruční úhrada → faktura automaticky
$proforma = $s->issuedPaymentRequest($ctx, ['contactId' => $contactId, 'customer' => null, 'issueDate' => '2026-03-02',
	'periodFrom' => '2026-04-01', 'periodTo' => '2026-04-30', 'items' => [['name' => 'Předplatné duben', 'unitPrice' => '3000']]]);
// odběratel se mezitím přestěhoval – faktura má aktuální adresu z kontaktu
$contacts->handle($ctx, $contactId, ['name' => 'Předplatitel s.r.o.', 'ico' => '87654321', 'street' => 'Nová 5', 'city' => 'Praha']);
$settled = $pay($proforma->id, '3000.00', '2026-03-15');
Assert::true($settled->isSettled());
Assert::same(['paid', '3000.00', 'invoice'], [$settled->paymentStatus, $settled->settledAmount, $settled->relatedDocumentType]);
Assert::same([], $settled->payments);
$invoice = $get((int) $settled->relatedDocumentId);
Assert::same(['2611000001', '2631000001', '2026-03-20', '2026-03-20', '2026-03-20'],
	[$invoice->number, $invoice->variableSymbol, $invoice->issueDate, $invoice->dueDate, $invoice->taxableSupplyDate]);
Assert::same(['paid', '3000.00', 'proforma', $proforma->id], [$invoice->paymentStatus, $invoice->paidAmount, $invoice->relatedDocumentType, $invoice->relatedDocumentId]);
Assert::same(['Nová 5', 'Praha', 'Předplatné duben', '2026-04-01', '2026-04-30'],
	[$invoice->customer->street, $invoice->customer->city, $invoice->items[0]->name, $invoice->periodFrom, $invoice->periodTo]);
Assert::same(['2026-03-15'], array_map(static fn($p) => $p->paidOn, $invoice->payments));
Assert::true($invoice->isFromProforma());
Assert::true($s->get(GetInvoiceQuery::class)->verifyIntegrity($ctx, $invoice->id));
// příjem jen jednou, u faktury s datem úhrady
Assert::same('3000.00', $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2026)->income);
$journal = $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2026, 'month' => 3]);
Assert::same(['3000.00', [$invoice->id]], [$journal->totals->incomeTaxable, array_values(array_unique(array_map(static fn($r) => $r->documentId, $journal->rows)))]);
// vyřízená výzva je neměnná
Assert::exception(static fn() => $pay($proforma->id, '1.00', '2026-03-20'), DomainError::class, 'proforma.settled');
Assert::exception(static fn() => $s->get(CancelInvoiceHandler::class)->handle($ctx, $proforma->id, '', $request), DomainError::class, 'proforma.settled');
Assert::exception(static fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $proforma->id, ['customer' => ['name' => 'X'], 'items' => [['name' => 'X', 'unitPrice' => '1']]], $request), DomainError::class);
Assert::exception(static fn() => $s->get(IssueInvoiceFromProformaHandler::class)->handle($ctx, $proforma->id), DomainError::class, 'proforma.already_invoiced');

// --- částečná úhrada: bez faktury; ruční faktura na celou částku, doplatek z banky na VS výzvy → faktura
$partial = $s->issuedPaymentRequest($ctx, ['items' => [['name' => 'Předplatné Q2', 'unitPrice' => '9000']]]);
Assert::same(['partially_paid', null], [($p = $pay($partial->id, '1000.00', '2026-03-16'))->paymentStatus, $p->relatedDocumentId]);
$manual = $s->get(IssueInvoiceFromProformaHandler::class)->handle($ctx, $partial->id);
Assert::same(['2611000002', $partial->variableSymbol, '9000.00', '1000.00', 'partially_paid'],
	[$manual->number, $manual->variableSymbol, $manual->total, $manual->paidAmount, $manual->paymentStatus]);
Assert::true($get($partial->id, $request)->isSettled());
$s->bankTransaction($ctx, $account, '2026-03-21', '8000.00', $partial->variableSymbol);
Assert::same(1, $s->get(MatchBankTransactionsHandler::class)->handle($ctx)->matchedCount);
Assert::same('paid', $get($manual->id)->paymentStatus);

// --- úhrada z banky (VS výzvy + přesná částka) → faktura, platba s vazbou na pohyb patří faktuře
$fromBank = $s->issuedPaymentRequest($ctx, ['items' => [['name' => 'Licence', 'unitPrice' => '1500']]]);
$s->bankTransaction($ctx, $account, '2026-03-19', '1500.00', $fromBank->variableSymbol);
Assert::same(1, $s->get(MatchBankTransactionsHandler::class)->handle($ctx)->matchedCount);
$bankSettled = $get($fromBank->id, $request);
$bankInvoice = $get((int) $bankSettled->relatedDocumentId);
Assert::same(['2611000003', 'paid', true], [$bankInvoice->number, $bankInvoice->paymentStatus, $bankInvoice->payments[0]->fromBankTransaction]);

// --- storno faktury z výzvy: platby zpět na výzvu, výzva „uhrazená bez faktury“, faktura znovu ručně
$cancelled = $s->get(CancelInvoiceHandler::class)->handle($ctx, $bankInvoice->id, 'špatná položka');
Assert::same(['cancelled', '0.00', $fromBank->id], [$cancelled->status, $cancelled->paidAmount, $cancelled->relatedDocumentId]);
$reopened = $get($fromBank->id, $request);
Assert::same([false, 'paid', null, true], [$reopened->isSettled(), $reopened->paymentStatus, $reopened->relatedDocumentId, $reopened->awaitsInvoice()]);
Assert::count(1, $reopened->payments);
Assert::same([$fromBank->id], array_map(static fn($d) => $d->getId(), $s->get(DocumentRepository::class)->listAwaitingInvoice($ctx->companyId())));
$again = $s->get(IssueInvoiceFromProformaHandler::class)->handle($ctx, $fromBank->id);
Assert::same(['2611000004', 'paid'], [$again->number, $again->paymentStatus]);

// --- automat vypnutý: uhrazená výzva čeká na ruční fakturu
$s->get(SaveProformaSettingsHandler::class)->handle($ctx, ['autoInvoice' => false]);
$manualOnly = $s->issuedPaymentRequest($ctx);
Assert::true($pay($manualOnly->id, '3000.00', '2026-03-20')->awaitsInvoice());
$s->get(SaveProformaSettingsHandler::class)->handle($ctx, ['autoInvoice' => true]);

// --- jiné IČO kontaktu než na výzvě (jiný subjekt): automat se zastaví, platba zůstane
$other = $s->issuedPaymentRequest($ctx, ['contactId' => $contactId, 'customer' => null]);
$contacts->handle($ctx, $contactId, ['name' => 'Nástupce s.r.o.', 'ico' => '11223344', 'city' => 'Praha']);
$blocked = $pay($other->id, '3000.00', '2026-03-20');
Assert::same([true, null], [$blocked->awaitsInvoice(), $blocked->relatedDocumentId]);
Assert::contains('proforma.invoice_failed', array_map(static fn($e) => $e->action, $s->get(GetInvoiceQuery::class)->audit($ctx, $other->id, $request)));

// --- plátce DPH: DUZP = datum úhrady (i v předchozím měsíci); faktura před úhradou s obdobím → konec období
$s->vatPayerSince($ctx, '2026-03-01');
$s->clock()->set('2026-04-03 10:00:00');
$payer = $s->issuedPaymentRequest($ctx, ['issueDate' => '2026-03-25']);
Assert::same(['with_vat', '3630.00'], [$payer->vatMode, $payer->total]); // výzva plátce s DPH (informativně, není daňový doklad)
$payerInvoice = $get((int) $pay($payer->id, '3630.00', '2026-03-30')->relatedDocumentId);
Assert::same(['2026-04-03', '2026-03-30'], [$payerInvoice->issueDate, $payerInvoice->taxableSupplyDate]);
Assert::same(['with_vat', '3000.00', '630.00', '3630.00', 'paid'], [$payerInvoice->vatMode, $payerInvoice->subtotal, $payerInvoice->vatTotal, $payerInvoice->total, $payerInvoice->paymentStatus]);
// PDF uhrazené faktury z výzvy plátce: titulek, odkaz na výzvu, „neplaťte“, bez QR platby
$pdf = $s->get(App\Application\Pdf\GetInvoicePdfQuery::class)->handle($ctx, $payerInvoice->id);
$file = tempnam(sys_get_temp_dir(), 'pdf');
file_put_contents($file, $pdf->content);
$text = (string) preg_replace('~[ \x{00A0}]+~u', ' ', (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -'));
unlink($file);
foreach (["Faktura – daňový doklad {$payerInvoice->number}", "Na základě výzvy k úhradě č. {$payer->number}.", 'Uhrazeno – neplaťte.'] as $needle) {
	Assert::contains($needle, $text);
}
Assert::notContains('/Subtype /Image', $pdf->content);
$early = $s->issuedPaymentRequest($ctx, ['periodFrom' => '2026-05-01', 'periodTo' => '2026-05-31']);
$earlyInvoice = $s->get(IssueInvoiceFromProformaHandler::class)->handle($ctx, $early->id);
Assert::same(['unpaid', '2026-05-31', $early->variableSymbol], [$earlyInvoice->paymentStatus, $earlyInvoice->taxableSupplyDate, $earlyInvoice->variableSymbol]);

// --- REST: platba výzvy → faktura; faktura z výzvy ručně
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$base = "/companies/{$ctx->companyId()}/payment-requests";
$restProforma = $s->issuedPaymentRequest($ctx);
$paid = $http->rest('POST', "$base/{$restProforma->id}/payments", $token, ['amount' => '3630.00', 'paidOn' => '2026-04-03'], ['Idempotency-Key' => 'pr-pay-1']);
Assert::same(201, $paid['status'], $paid['body']);
Assert::same('invoice', $paid['json']['relatedDocumentType']);
$restManual = $s->issuedPaymentRequest($ctx);
$created = $http->rest('POST', "$base/{$restManual->id}/invoice", $token, [], ['Idempotency-Key' => 'pr-inv-1']);
Assert::same(201, $created['status'], $created['body']);
Assert::same(['invoice', $restManual->id], [$created['json']['type'], $created['json']['relatedDocumentId']]);
Assert::same(409, $http->rest('POST', "$base/{$restManual->id}/invoice", $token, [], ['Idempotency-Key' => 'pr-inv-2'])['status']);
