<?php

/**
 * Opravný daňový doklad: jen k faktuře s DPH, plná oprava předvyplněná
 * zápornými cenami, částečná úpravou, kladný součet a oprava nad fakturu odmítnuty, povinný důvod, řada OD,
 * vazba ODD → faktura a seznam oprav u faktury, storno odeslané faktury plátce odmítnuto, vrácení peněz zápornou
 * platbou (ručně i spárováním odchozího pohybu z banky), zápočet proti jiné faktuře odběratele, obrat a příjmy se
 * sníží, PDF, e-mail šablonou correction_issued, REST.
 */

declare(strict_types=1);

use App\Application\Bank\AssignBankTransactionHandler;
use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\CreateCorrectionDraftHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\OffsetCorrectionHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Mail\PrepareInvoiceEmailQuery;
use App\Application\Shared\ValidationFailed;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 10:00:00');
$ctx = $s->newTenant('Olda Opravný');
$s->vatPayerSince($ctx, '2026-01-01');
$account = $s->bankAccount($ctx);
$od = IssuedDocumentKind::Correction;
$create = $s->get(CreateCorrectionDraftHandler::class);
$issue = $s->get(IssueInvoiceHandler::class);
$get = $s->get(GetInvoiceQuery::class);

$invoice = $s->issued($ctx, ['items' => [['name' => 'Vývoj', 'quantity' => '10', 'unitPrice' => '1000'], ['name' => 'Kniha', 'unitPrice' => '500', 'vatRate' => '12']]]);
Assert::same('12660.00', $invoice->total);
$s->get(MarkInvoiceSentHandler::class)->handle($ctx, $invoice->id); // odběratel ji dostal
$s->get(RecordPaymentHandler::class)->handle($ctx, $invoice->id, ['amount' => '12660.00', 'paidOn' => '2026-03-10', 'bankAccountId' => $account]);

// storno odeslané faktury plátce nejde – opravný doklad
Assert::exception(fn() => $s->get(CancelInvoiceHandler::class)->handle($ctx, $invoice->id, 'chyba'), DomainError::class);

// plná oprava: koncept se zápornými cenami, řada OD, vazba na fakturu
$draft = $create->handle($ctx, $invoice->id, ['reason' => 'Zrušení zakázky']);
Assert::same(['correction', 'draft', 'with_vat', '-10500.00', '-2160.00', '-12660.00', 'Zrušení zakázky', $invoice->id, 'invoice'],
	[$draft->type, $draft->status, $draft->vatMode, $draft->subtotal, $draft->vatTotal, $draft->total, $draft->correctionReason, $draft->relatedDocumentId, $draft->relatedDocumentType]);
// částečná oprava: sleva 10 % z vývoje
$partial = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $draft->id, [
	'customer' => ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'], 'correctionReason' => 'Sleva 10 % z vývoje – reklamace',
	'items' => [['name' => 'Sleva – Vývoj', 'quantity' => '1', 'unitPrice' => '-1000', 'vatRate' => '21']],
], $od);
Assert::same(['-1000.00', '-210.00', '-1210.00', 'Sleva 10 % z vývoje – reklamace'], [$partial->subtotal, $partial->vatTotal, $partial->total, $partial->correctionReason]);
$issued = $issue->handle($ctx, $partial->id, null, $od);
Assert::same(['2641000001', '2026-03-10', 'payer'], [$issued->number, $issued->taxableSupplyDate, $issued->supplier->vatStatus]);
Assert::true($get->verifyIntegrity($ctx, $issued->id, $od));
Assert::same([[$issued->id, '2641000001', '-1210.00']], array_map(static fn($c) => [$c->id, $c->number, $c->total], $get->handle($ctx, $invoice->id)->corrections));

// kladný součet, oprava nad fakturu a chybějící důvod odmítnuty
$up = $create->handle($ctx, $invoice->id, ['reason' => 'X']);
$s->get(UpdateInvoiceHandler::class)->handle($ctx, $up->id, ['customer' => ['name' => 'Odběratel s.r.o.'], 'correctionReason' => 'X', 'items' => [['name' => 'Navýšení', 'unitPrice' => '100']]], $od);
Assert::exception(fn() => $issue->handle($ctx, $up->id, null, $od), DomainError::class, 'correction.total_not_negative');
$s->get(UpdateInvoiceHandler::class)->handle($ctx, $up->id, ['customer' => ['name' => 'Odběratel s.r.o.'], 'correctionReason' => 'X', 'items' => [['name' => 'Moc', 'unitPrice' => '-20000']]], $od);
Assert::exception(fn() => $issue->handle($ctx, $up->id, null, $od), DomainError::class, 'correction.exceeds_original');
// k faktuře bez DPH opravný doklad nejde
$nonVat = $s->issued($ctx, ['taxableSupplyDate' => '2025-12-20', 'issueDate' => '2026-03-10']);
Assert::same('none', $nonVat->vatMode);
Assert::exception(fn() => $create->handle($ctx, $nonVat->id, ['reason' => 'X']), DomainError::class, 'correction.original_invalid');

// vrácení peněz: kladná částka na vstupu, záporná platba, stav uhrazeno
$refund = $s->get(RecordPaymentHandler::class)->handle($ctx, $issued->id, ['amount' => '1210.00', 'paidOn' => '2026-03-10', 'bankAccountId' => $account], $od);
Assert::same(['paid', '-1210.00', '0.00'], [$refund->paymentStatus, $refund->paidAmount, $refund->remainingAmount]);

// vrácení z banky: odchozí pohyb s VS opravného dokladu a nevrácenou částkou se spáruje sám (záporná platba)
$customer = ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'];
$correct = static function (string $reason, string $unitPrice) use ($s, $ctx, $create, $issue, $invoice, $od) {
	$draft = $create->handle($ctx, $invoice->id, ['reason' => $reason]);
	$s->get(UpdateInvoiceHandler::class)->handle($ctx, $draft->id, ['customer' => ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'], 'correctionReason' => $reason,
		'items' => [['name' => $reason, 'unitPrice' => $unitPrice, 'vatRate' => '21']]], $od);
	return $issue->handle($ctx, $draft->id, null, $od);
};
$bankRefund = $correct('Vrácení zálohy', '-500');
Assert::same('-605.00', $bankRefund->total);
$incoming = $s->bankTransaction($ctx, $account, '2026-03-10', '605.00', $bankRefund->variableSymbol);
$outgoing = $s->bankTransaction($ctx, $account, '2026-03-10', '-605.00', $bankRefund->variableSymbol);
Assert::same(1, $s->get(MatchBankTransactionsHandler::class)->handle($ctx)->matchedCount);
$paired = $get->handle($ctx, $bankRefund->id, $od);
Assert::same(['paid', '-605.00', '0.00'], [$paired->paymentStatus, $paired->paidAmount, $paired->remainingAmount]);
Assert::same([$outgoing, '-605.00'], [$paired->payments[0]->bankTransactionId, $paired->payments[0]->amount]);
// příchozí platba k opravnému dokladu nepatří
Assert::exception(fn() => $s->get(AssignBankTransactionHandler::class)->handle($ctx, $incoming, ['documentId' => $bankRefund->id]), ValidationFailed::class);
// ruční přiřazení odchozího pohybu (částečné vrácení)
$manualRefund = $correct('Reklamace', '-1000');
$partialTx = $s->bankTransaction($ctx, $account, '2026-03-10', '-1000.00');
$s->get(AssignBankTransactionHandler::class)->handle($ctx, $partialTx, ['documentId' => $manualRefund->id]);
Assert::same(['partially_paid', '-1000.00', '210.00'], array_values(array_intersect_key((array) $get->handle($ctx, $manualRefund->id, $od), array_flip(['paymentStatus', 'paidAmount', 'remainingAmount']))));

// zápočet zbytku proti jiné neuhrazené faktuře odběratele (bez pohybu peněz)
$offset = $s->get(OffsetCorrectionHandler::class);
$other = $s->issued($ctx, ['items' => [['name' => 'Údržba', 'unitPrice' => '100']]]); // 121 Kč
$stranger = $s->issued($ctx, ['customer' => ['name' => 'Jiný s.r.o.', 'city' => 'Praha']]);
Assert::same([$nonVat->id, $other->id], array_map(static fn($c) => $c->id, $offset->candidates($ctx, $manualRefund->id))); // i faktura bez DPH; opravovaná je uhrazená
Assert::exception(fn() => $offset->handle($ctx, $manualRefund->id, ['invoiceId' => $stranger->id]), ValidationFailed::class);
Assert::exception(fn() => $offset->handle($ctx, $manualRefund->id, ['invoiceId' => $other->id, 'amount' => '200.00']), ValidationFailed::class);
$afterOffset = $offset->handle($ctx, $manualRefund->id, ['invoiceId' => $other->id]);
Assert::same(['partially_paid', '89.00'], [$afterOffset->paymentStatus, $afterOffset->remainingAmount]);
Assert::same(['-121.00', "Zápočet s fakturou {$other->number}"], [$afterOffset->payments[1]->amount, $afterOffset->payments[1]->note]);
$otherAfter = $get->handle($ctx, $other->id);
Assert::same(['paid', "Zápočet s opravným dokladem {$manualRefund->number}", null], [$otherAfter->paymentStatus, $otherAfter->payments[0]->note, $otherAfter->payments[0]->bankAccountId]);
Assert::same([], $offset->candidates($ctx, $bankRefund->id)); // celý vrácený

// obrat se sníží o opravy (bez DPH): 10 500 − 1 000 − 500 − 1 000 + 100 (Údržba) + 10 000 (Jiný); faktura bez DPH
// s DUZP 2025 do obratu 2026 nepatří. Příjmy = platby bez DPH: 10 500 − 1 000 − 500 − 826,45 (1 000 z 1 210)
// − 100 + 100 (zápočet se vyruší)
$overview = $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2026);
Assert::same(['8173.55', '18100.00'], [$overview->income, $overview->turnover]);

// PDF
$file = tempnam(sys_get_temp_dir(), 'pdf');
file_put_contents($file, $s->get(App\Application\Pdf\GetInvoicePdfQuery::class)->handle($ctx, $issued->id, $od)->content);
$text = (string) preg_replace('~[ \x{00A0}]+~u', ' ', (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -'));
unlink($file);
foreach (['Opravný daňový doklad 2641000001', "Opravný daňový doklad k faktuře č. {$invoice->number}.", 'Důvod opravy: Sleva 10 % z vývoje – reklamace', '1 210,00'] as $needle) {
	Assert::contains($needle, $text);
}

// e-mail opravného dokladu: vlastní šablona s číslem opravované faktury a důvodem
$mail = $s->get(PrepareInvoiceEmailQuery::class)->handle($ctx, $issued->id, [], $od);
Assert::same(['correction_issued', ['correction_issued']], [$mail->templateType, $mail->allowedTemplates]);
Assert::same("Opravný daňový doklad {$issued->number} k faktuře {$invoice->number} – Olda Opravný", $mail->subject);
Assert::contains('Důvod opravy: Sleva 10 % z vývoje – reklamace', $mail->bodyText);
Assert::notContains('correction_issued', $s->get(PrepareInvoiceEmailQuery::class)->handle($ctx, $invoice->id)->allowedTemplates);

// REST
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$c = $ctx->companyId();
$restDraft = $http->rest('POST', "/companies/$c/invoices/{$invoice->id}/corrections", $token, ['reason' => 'Vrácení zboží']);
Assert::same([201, 'correction'], [$restDraft['status'], $restDraft['json']['type'] ?? null], $restDraft['body']);
Assert::same(200, $http->rest('GET', "/companies/$c/corrections/{$issued->id}", $token)['status']);
Assert::same(404, $http->rest('GET', "/companies/$c/corrections/{$invoice->id}", $token)['status']); // faktura není opravný doklad
Assert::same(200, $http->rest('GET', "/companies/$c/corrections/{$manualRefund->id}/offset-candidates", $token)['status']);
$restOther = $s->issued($ctx, ['items' => [['name' => 'Konzultace', 'unitPrice' => '50']]]);
$restOffset = $http->rest('POST', "/companies/$c/corrections/{$manualRefund->id}/offsets", $token, ['invoiceId' => $restOther->id], ['Idempotency-Key' => 'od-offset-1']);
Assert::same([201, '28.50'], [$restOffset['status'], $restOffset['json']['remainingAmount'] ?? null], $restOffset['body']);
