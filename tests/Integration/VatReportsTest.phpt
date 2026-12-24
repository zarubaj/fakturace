<?php

/**
 * Reporty plátce DPH: příjmy daňové evidence a peněžní deník bez DPH
 * (poměr základ / celkem), výdaj s nárokem na odpočet jen základ (poměrný odpočet část daně), obrat pro DPH bez daně
 * v Kč, limity podle stavu – plátce čtvrtletní limit, neplátce limity registrace; doklad neplátce beze změny.
 */

declare(strict_types=1);

use App\Application\Expense\RecordReceivedPaymentHandler;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Finance\CashJournalQuery;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Tax\GetTaxOverviewQuery;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-20 10:00:00');
$ctx = $s->newTenant('Olga Obratová');
$account = $s->bankAccount($ctx);
// neplátce do konce února, plátce od 1. 3.
$nonPayer = $s->issued($ctx, ['issueDate' => '2026-02-10', 'items' => [['name' => 'Únor', 'unitPrice' => '5000']]]);
$s->vatPayerSince($ctx, '2026-03-01');
$payer = $s->issued($ctx, ['issueDate' => '2026-03-02', 'items' => [['name' => 'Březen', 'unitPrice' => '10000']]]);
Assert::same('12100.00', $payer->total);
$pay = $s->get(RecordPaymentHandler::class);
$pay->handle($ctx, $nonPayer->id, ['amount' => '5000.00', 'paidOn' => '2026-03-03', 'bankAccountId' => $account]);
$pay->handle($ctx, $payer->id, ['amount' => '6050.00', 'paidOn' => '2026-03-04', 'bankAccountId' => $account]); // polovina

// přijaté: plný odpočet → výdaj = základ; poměrný odpočet 50 % → výdaj = základ + polovina daně; bez nároku = celé
$save = $s->get(SaveReceivedDocumentHandler::class);
$received = static fn(string $number, array $extra = []) => $save->handle($ctx, null, $extra + ['supplier' => ['name' => 'Dodavatel'], 'supplierNumber' => $number,
	'issueDate' => '2026-03-05', 'taxableSupplyDate' => '2026-03-05', 'receivedAt' => '2026-03-05', 'record' => true, 'items' => [['name' => 'Služba', 'unitPrice' => '1000', 'vatRate' => '21']]]);
$full = $received('A');
$half = $received('B', ['vatDeductionRatio' => 50]);
$no = $received('C', ['vatDeductible' => false]);
foreach ([$full, $half, $no] as $doc) {
	$s->get(RecordReceivedPaymentHandler::class)->handle($ctx, $doc->id, ['amount' => '1210.00', 'paidOn' => '2026-03-06']);
}

$t = $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2026, 'month' => 3])->totals;
Assert::same(['10000.00', '3315.00'], [$t->incomeTaxable, $t->expenseTaxable]); // 5 000 + 5 000; 1 000 + 1 105 + 1 210

$overview = $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2026);
Assert::same(['10000.00', '15000.00', true], [$overview->income, $overview->turnover, $overview->vatPayer]);
$codes = array_map(static fn($l) => $l->code, $overview->limits);
Assert::contains('vat_quarterly', $codes);
Assert::notContains('vat_turnover', $codes);
