<?php

/**
 * Párování odchozích plateb s přijatými doklady (VS + částka, platba kartou ±1 den a vypínač, více shod = kandidáti),
 * učení protiúčtu, doklad v cizí měně (VS + ČNB ±5 %), přijatý doklad z pohybu.
 */

declare(strict_types=1);

use App\Application\Bank\AssignBankTransactionHandler;
use App\Application\Bank\GetBankTransactionQuery;
use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Bank\SaveBankSettingsHandler;
use App\Application\Company\SavePaymentMethodHandler;
use App\Application\Contact\ListContactsQuery;
use App\Application\Contact\SaveContactHandler;
use App\Application\Expense\CreateReceivedFromTransactionHandler;
use App\Application\Expense\GetReceivedDocumentQuery;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 12:00:00');
$ctx = $s->newTenant('Jana Testovací', bankAccount: false);
$accountId = $s->bankAccount($ctx);
$save = $s->get(SaveReceivedDocumentHandler::class);
$get = static fn(int $id) => $s->get(GetReceivedDocumentQuery::class)->handle($ctx, $id);
$match = static fn() => $s->get(MatchBankTransactionsHandler::class)->handle($ctx);
$detail = static fn(int $id) => $s->get(GetBankTransactionQuery::class)->handle($ctx, $id);
$cardId = $s->get(SavePaymentMethodHandler::class)->handle($ctx, null, ['code' => 'card', 'label' => 'Kartou'])->id;
$supplierId = $s->get(SaveContactHandler::class)->handle($ctx, null, ['name' => 'Dodavatel s.r.o.', 'ico' => '27082440'])->id;

$invoice = static fn(array $over = []) => $save->handle($ctx, null, $over + [
	'contactId' => $supplierId, 'supplierNumber' => 'FV-' . bin2hex(random_bytes(3)), 'variableSymbol' => '20260042',
	'issueDate' => '2026-03-02', 'receivedAt' => '2026-03-03', 'dueDate' => '2026-03-16', 'record' => true,
	'items' => [['name' => 'Služba', 'unitPrice' => '1000.00', 'vatRate' => '21']],
]);

// 1) VS + přesná částka → automaticky; protiúčet se uloží ke kontaktu dodavatele
$doc = $invoice();
$tx = $s->bankTransaction($ctx, $accountId, '2026-03-12', '-1210.00', '20260042', '2800000000', '2010');
Assert::same(1, $match()->matchedCount);
Assert::same('paid', $get($doc->id)->paymentStatus);
Assert::same('matched', $detail($tx)->transaction->matchStatus);
Assert::same('received', $detail($tx)->payments[0]->direction);
Assert::same(['2800000000/2010'], array_map(fn($a) => $a->formatted, $s->get(ListContactsQuery::class)->get($ctx, $supplierId)->bankAccounts));

// příchozí platba se k přijatému dokladu přiřadit nedá a naopak
$in = $s->bankTransaction($ctx, $accountId, '2026-03-12', '1210.00', '20260042');
$open = $invoice(['variableSymbol' => '777']);
Assert::exception(fn() => $s->get(AssignBankTransactionHandler::class)->handle($ctx, $in, ['documentId' => $open->id]), ValidationFailed::class);

// 2) kandidáti odchozí platby: přijaté doklady, protiúčet kontaktu nahoře
$noVs = $s->bankTransaction($ctx, $accountId, '2026-03-13', '-1210.00', null, '2800000000', '2010');
Assert::same(0, $match()->matchedCount); // bez VS a ne kartou → nic
$candidates = $detail($noVs)->candidates;
Assert::same($open->id, $candidates[0]->documentId);
Assert::true($candidates[0]->accountMatch && $candidates[0]->amountMatch);
Assert::same('received', $candidates[0]->direction);
$s->get(AssignBankTransactionHandler::class)->handle($ctx, $noVs, ['documentId' => $open->id]);
Assert::same('paid', $get($open->id)->paymentStatus);

// 3) účtenka kartou: přesná částka, datum ±1 den, bez VS → automaticky
$receipt = $save->handle($ctx, null, [
	'type' => 'receipt', 'supplier' => ['name' => 'Benzina'], 'issueDate' => '2026-03-08', 'receivedAt' => '2026-03-08',
	'paymentMethodId' => $cardId, 'pricesIncludeVat' => true, 'record' => true, 'items' => [['name' => 'Nafta', 'unitPrice' => '1543.20', 'vatRate' => '21']],
]);
Assert::same('unpaid', $receipt->paymentStatus);
$cardTx = $s->bankTransaction($ctx, $accountId, '2026-03-09', '-1543.20', null, null, null, 'BENZINA PRAHA');
Assert::same(1, $match()->matchedCount);
Assert::same('paid', $get($receipt->id)->paymentStatus);

// mimo okno ±1 den, nebo dvě shody → nic; vypnuté párování kartou → nic
$far = $save->handle($ctx, null, ['type' => 'receipt', 'supplier' => ['name' => 'Shell'], 'issueDate' => '2026-03-01', 'paymentMethodId' => $cardId, 'record' => true,
	'items' => [['name' => 'Nafta', 'unitPrice' => '800.00', 'vatRate' => 'none']]]);
$s->bankTransaction($ctx, $accountId, '2026-03-05', '-800.00');
Assert::same(0, $match()->matchedCount);
foreach (['2026-03-09', '2026-03-10'] as $date) {
	$save->handle($ctx, null, ['type' => 'receipt', 'supplier' => ['name' => 'Kavárna'], 'issueDate' => $date, 'paymentMethodId' => $cardId, 'record' => true,
		'items' => [['name' => 'Káva', 'unitPrice' => '95.00', 'vatRate' => 'none']]]);
}
$twice = $s->bankTransaction($ctx, $accountId, '2026-03-10', '-95.00');
Assert::same(0, $match()->matchedCount);
Assert::count(2, array_filter($detail($twice)->candidates, fn($c) => $c->amountMatch));
$s->get(SaveBankSettingsHandler::class)->handle($ctx, ['cardAutoMatch' => false]);
$last = $save->handle($ctx, null, ['type' => 'receipt', 'supplier' => ['name' => 'Lékárna'], 'issueDate' => '2026-03-10', 'paymentMethodId' => $cardId, 'record' => true,
	'items' => [['name' => 'Vitamíny', 'unitPrice' => '321.00', 'vatRate' => 'none']]]);
$s->bankTransaction($ctx, $accountId, '2026-03-10', '-321.00');
Assert::same(0, $match()->matchedCount);
$s->get(SaveBankSettingsHandler::class)->handle($ctx, ['cardAutoMatch' => true]);
Assert::same(1, $match()->matchedCount);

// 4) doklad v EUR, platba z CZK účtu: VS a částka v toleranci ±5 % od odhadu (fixtura EUR = 25) → celý doklad uhrazen
$eur = $invoice(['variableSymbol' => '9001', 'currency' => 'EUR', 'items' => [['name' => 'SaaS', 'unitPrice' => '100.00', 'vatRate' => 'none']]]);
$s->bankTransaction($ctx, $accountId, '2026-03-14', '-2480.00', '9001');
Assert::same(1, $match()->matchedCount);
$eurPaid = $get($eur->id);
Assert::same(['paid', '100.00', '2480.00'], [$eurPaid->paymentStatus, $eurPaid->payments[0]->amount, $eurPaid->payments[0]->nativeAmount]);
// mimo toleranci → jen kandidát
$eur2 = $invoice(['variableSymbol' => '9002', 'currency' => 'EUR', 'items' => [['name' => 'SaaS', 'unitPrice' => '100.00', 'vatRate' => 'none']]]);
$outside = $s->bankTransaction($ctx, $accountId, '2026-03-14', '-2700.00', '9002');
Assert::same(0, $match()->matchedCount);
Assert::same($eur2->id, $detail($outside)->candidates[0]->documentId);

// 5) přijatý doklad z nespárovaného pohybu: dodavatel podle protiúčtu, rovnou spárovaný
$fresh = $s->bankTransaction($ctx, $accountId, '2026-03-15', '-399.00', null, '2800000000', '2010', 'Licence');
$defaults = $s->get(CreateReceivedFromTransactionHandler::class)->defaults($ctx, $fresh);
Assert::same([$supplierId, 'invoice', '2026-03-15'], [$defaults['contactId'], $defaults['type'], $defaults['issueDate']]);
$created = $s->get(CreateReceivedFromTransactionHandler::class)->handle($ctx, $fresh, ['supplierNumber' => 'LIC-1']);
Assert::same(['issued', 'paid', '399.00', 'Licence'], [$created->status, $created->paymentStatus, $created->total, $created->items[0]->name]);
Assert::same('matched', $detail($fresh)->transaction->matchStatus);
Assert::exception(fn() => $s->get(CreateReceivedFromTransactionHandler::class)->handle($ctx, $fresh, ['supplierNumber' => 'LIC-2']), DomainError::class);
