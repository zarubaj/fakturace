<?php

/** Přijaté doklady: DPH po položkách (bez / s DPH), zaevidování do řady PF, úpravy, úhrady, storno, mazání, oddělení od faktur. */

declare(strict_types=1);

use App\Application\Contact\SaveContactHandler;
use App\Application\Expense\CancelReceivedDocumentHandler;
use App\Application\Expense\DeleteReceivedDocumentHandler;
use App\Application\Expense\GetReceivedDocumentQuery;
use App\Application\Expense\ListReceivedDocumentsQuery;
use App\Application\Expense\RecordReceivedDocumentHandler;
use App\Application\Expense\RecordReceivedPaymentHandler;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 12:00:00');
$ctx = $s->newTenant();
$other = $s->newTenant('Jiná firma');
$save = $s->get(SaveReceivedDocumentHandler::class);
$get = $s->get(GetReceivedDocumentQuery::class);

$supplierId = $s->get(SaveContactHandler::class)->handle($ctx, null, [
	'name' => 'Alza.cz a.s.', 'ico' => '27082440', 'bankAccounts' => [['accountNumber' => '2800000000', 'bankCode' => '2010']],
])->id;

// koncept faktury: ceny bez DPH, sazby 21 a 12 a mimo DPH; účet dodavatele z kontaktu; výchozí kategorie výdajů
$input = [
	'contactId' => $supplierId,
	'supplierNumber' => 'FV-2026-0042',
	'variableSymbol' => '20260042',
	'issueDate' => '2026-03-02',
	'taxableSupplyDate' => '2026-02-27',
	'receivedAt' => '2026-03-05',
	'dueDate' => '2026-03-16',
	'items' => [
		['name' => 'Monitor', 'quantity' => '1', 'unitPrice' => '4999.00', 'vatRate' => '21'],
		['name' => 'Kniha', 'quantity' => '2', 'unitPrice' => '250.00', 'vatRate' => '12'],
		['name' => 'Poštovné', 'quantity' => '1', 'unitPrice' => '89.00', 'vatRate' => 'none'],
	],
	'declaredTotal' => '6697.79',
];
$draft = $save->handle($ctx, null, $input);
Assert::same('draft', $draft->status);
Assert::null($draft->number);
Assert::same('5588.00', $draft->subtotal);
Assert::same('1109.79', $draft->vatTotal); // 1049,79 + 60,00
Assert::same('6697.79', $draft->total);
Assert::null($draft->declaredTotalDifference);
Assert::same([['vatRate' => '21', 'base' => '4999.00', 'vat' => '1049.79', 'baseNative' => null, 'vatNative' => null], ['vatRate' => '12', 'base' => '500.00', 'vat' => '60.00', 'baseNative' => null, 'vatNative' => null]], array_map(fn($l) => $l->toArray(), $draft->vatSummary));
Assert::same('2800000000/2010', $draft->supplierBank->formatted());
Assert::same('Alza.cz a.s.', $draft->supplier->name);
Assert::null($draft->categoryId); // výchozí kategorie výdajů není nastavená
Assert::same('2026-03', $draft->vatDeductionPeriod); // pozdější z DUZP (2/2026) a přijetí (3/2026)
Assert::true($draft->effectiveTaxDeductible);

// zaevidování: číslo z řady PF k datu přijetí
$recorded = $s->get(RecordReceivedDocumentHandler::class)->handle($ctx, $draft->id);
Assert::same('issued', $recorded->status);
Assert::same('2621000001', $recorded->number);
Assert::exception(fn() => $s->get(RecordReceivedDocumentHandler::class)->handle($ctx, $draft->id), DomainError::class);

// zaevidovaný jde upravit (i VS dodavatele); číslo zůstává; odchylka od částky dodavatele = varování
$updated = $save->handle($ctx, $draft->id, ['variableSymbol' => '99'] + $input);
Assert::same('99', $updated->variableSymbol);
Assert::same('2621000001', $updated->number);
$diff = $save->handle($ctx, $draft->id, ['declaredTotal' => '6700.00'] + $input);
Assert::same('-2.21', $diff->declaredTotalDifference);
// zaevidovaná faktura bez čísla dodavatele nejde
Assert::exception(fn() => $save->handle($ctx, $draft->id, ['supplierNumber' => null] + $input), DomainError::class, 'received.no_supplier_number');
// DUZP po přijetí nejde
Assert::exception(fn() => $save->handle($ctx, $draft->id, ['taxableSupplyDate' => '2026-03-06'] + $input), DomainError::class, 'received.supply_after_received');

// účtenka: ceny s DPH (součet sedí na účtenku), bez čísla dodavatele, splatnost = vystavení, rovnou zaevidovat
$receipt = $save->handle($ctx, null, [
	'type' => 'receipt', 'supplier' => ['name' => 'Kavárna U Rohu'], 'issueDate' => '2026-03-09', 'receivedAt' => '2026-03-09',
	'pricesIncludeVat' => true, 'record' => true,
	'items' => [['name' => 'Občerstvení', 'unitPrice' => '121.00', 'vatRate' => '12']],
]);
Assert::same('receipt', $receipt->type);
Assert::same('2621000002', $receipt->number);
Assert::same('121.00', $receipt->total);
Assert::same('12.96', $receipt->vatTotal);
Assert::same('108.04', $receipt->subtotal);
Assert::same('2026-03-09', $receipt->dueDate);
// bez způsobu úhrady = výchozí (převod) → neuhrazená; hotově → uhrazená datem nákupu
Assert::same('unpaid', $receipt->paymentStatus);
$cashId = array_values(array_filter($s->get(App\Application\Company\ListPaymentMethodsQuery::class)->handle($ctx), fn($m) => $m->code === 'cash'))[0]->id;
$cashReceipt = $save->handle($ctx, null, [
	'type' => 'receipt', 'supplier' => ['name' => 'Papírnictví'], 'issueDate' => '2026-03-08', 'receivedAt' => '2026-03-09',
	'paymentMethodId' => $cashId, 'record' => true, 'items' => [['name' => 'Papír', 'unitPrice' => '99.40', 'vatRate' => '21']],
]);
Assert::same('paid', $cashReceipt->paymentStatus);
Assert::same('2026-03-08', $cashReceipt->payments[0]->paidOn);
Assert::same('120.00', $cashReceipt->total); // hotově: zaokrouhlení na celé Kč (120,27 → 120)

// úhrada → stav, smazání úhrady
$paid = $s->get(RecordReceivedPaymentHandler::class)->handle($ctx, $draft->id, ['amount' => '6697.79', 'paidOn' => '2026-03-12']);
Assert::same('paid', $paid->paymentStatus);
Assert::exception(fn() => $s->get(DeleteReceivedDocumentHandler::class)->handle($ctx, $draft->id), DomainError::class, 'invoice.delete.has_payments');
$unpaid = $s->get(RecordReceivedPaymentHandler::class)->delete($ctx, $draft->id, $paid->payments[0]->id);
Assert::same('unpaid', $unpaid->paymentStatus);

// seznam: filtr typu a textu; faktury přijaté doklady nevidí (a naopak)
Assert::same(3, $s->get(ListReceivedDocumentsQuery::class)->handle($ctx)->total);
Assert::same([$receipt->id, $cashReceipt->id], array_map(fn($i) => $i->id, $s->get(ListReceivedDocumentsQuery::class)->handle($ctx, ['type' => 'receipt'])->items));
Assert::same([$draft->id], array_map(fn($i) => $i->id, $s->get(ListReceivedDocumentsQuery::class)->handle($ctx, ['query' => 'FV-2026'])->items));
Assert::same(0, $s->get(ListInvoicesQuery::class)->handle($ctx)->total);
Assert::exception(fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $draft->id), NotFound::class);
$invoice = $s->issued($ctx);
Assert::exception(fn() => $get->handle($ctx, $invoice->id), NotFound::class);
// úhrada přijatého dokladu není příjem v daňovém přehledu
$s->get(RecordReceivedPaymentHandler::class)->handle($ctx, $receipt->id, ['amount' => '121.00']);
Assert::same('0.00', $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2026, [])->income);
Assert::same('10000.00', $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2026, [])->turnover); // jen vydaná faktura

// storno a smazání; číslo posledního dokladu se vrátí řadě
$third = $save->handle($ctx, null, ['record' => true] + $input);
Assert::same('2621000004', $third->number);
$s->get(DeleteReceivedDocumentHandler::class)->handle($ctx, $third->id);
Assert::same('2621000004', $save->handle($ctx, null, ['record' => true] + $input)->number);
$cancelled = $s->get(CancelReceivedDocumentHandler::class)->handle($ctx, $draft->id, 'duplicita');
Assert::same('cancelled', $cancelled->status);
Assert::exception(fn() => $save->handle($ctx, $draft->id, $input), DomainError::class);

// izolace tenantu
Assert::exception(fn() => $get->handle($other, $draft->id), NotFound::class);
Assert::exception(fn() => $save->handle($other, null, ['contactId' => $supplierId] + $input), App\Application\Shared\ValidationFailed::class);

// sazby DPH podle DUZP (legislativa vat.rate.*): 15 % jen do 31. 12. 2023, 12 % až od 2024
$old = ['supplierNumber' => 'FV-2023-1', 'issueDate' => '2023-12-20', 'taxableSupplyDate' => '2023-12-20', 'receivedAt' => '2023-12-22', 'dueDate' => '2024-01-05',
	'items' => [['name' => 'Kniha', 'quantity' => '1', 'unitPrice' => '100.00', 'vatRate' => '15']], 'declaredTotal' => null] + $input;
Assert::same('15.00', $save->handle($ctx, null, $old)->items[0]->vatRate);
$error = Assert::exception(fn() => $save->handle($ctx, null, ['taxableSupplyDate' => '2026-02-27', 'issueDate' => '2026-03-02', 'receivedAt' => '2026-03-05', 'dueDate' => '2026-03-16'] + $old), App\Application\Shared\ValidationFailed::class)->errors[0];
Assert::same(['items.0.vatRate', 'vat.rate_invalid_at_date', '21 %, 12 %, 0 %'], [$error->field, $error->code, $error->params['rates']]);
Assert::exception(fn() => $save->handle($ctx, null, ['items' => [['name' => 'Kniha', 'quantity' => '1', 'unitPrice' => '100.00', 'vatRate' => '12']]] + $old), App\Application\Shared\ValidationFailed::class);
