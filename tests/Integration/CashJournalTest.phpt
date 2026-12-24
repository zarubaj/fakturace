<?php

/**
 * Peněžní deník a statistika: úhrady podle data úhrady rozpočítané na kategorie položek, přepis uznatelnosti,
 * pohyby bez dokladu podle kategorie (osobní = nedaňový, převod = průběžná položka), pohyby k zařazení, CSV.
 */

declare(strict_types=1);

use App\Application\Bank\CategorizeBankTransactionHandler;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Expense\RecordReceivedPaymentHandler;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Finance\CashJournalQuery;
use App\Application\Finance\IncomeExpenseStatsQuery;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Invoice\RecordPaymentHandler;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-20 12:00:00');
$ctx = $s->newTenant('Jana Testovací', bankAccount: false);
$main = $s->bankAccount($ctx);
$savings = $s->get(SaveBankAccountHandler::class)->handle($ctx, null, ['name' => 'Spořicí', 'accountNumber' => '2900692638', 'bankCode' => '2010'])->id;
$cat = [];
foreach ($s->get(ListCategoriesQuery::class)->handle($ctx) as $c) {
	$cat[(string) $c->code] = $c->id;
}

// vydaná faktura 10 000 (služby 8 000 + zboží 2 000), uhrazeno 5 000 v březnu → 4 000 + 1 000 daňový příjem
$invoice = $s->issued($ctx, ['issueDate' => '2026-02-10', 'items' => [
	['name' => 'Vývoj', 'unitPrice' => '8000'],
	['name' => 'Licence', 'unitPrice' => '2000', 'categoryId' => $cat['goods_sale']],
]]);
$s->get(RecordPaymentHandler::class)->handle($ctx, $invoice->id, ['amount' => '5000.00', 'paidOn' => '2026-03-05', 'bankAccountId' => $main]);

// přijaté: software 1 210 vč. DPH (výdaj = celá částka), reprezentace s přepisem na nedaňový
$save = $s->get(SaveReceivedDocumentHandler::class);
$software = $save->handle($ctx, null, ['supplier' => ['name' => 'JetBrains'], 'supplierNumber' => 'JB-1', 'issueDate' => '2026-03-01', 'receivedAt' => '2026-03-01',
	'categoryId' => $cat['software'], 'record' => true, 'items' => [['name' => 'IDE', 'unitPrice' => '1000', 'vatRate' => '21']]]);
$s->get(RecordReceivedPaymentHandler::class)->handle($ctx, $software->id, ['amount' => '1210.00', 'paidOn' => '2026-03-03']);
$dinner = $save->handle($ctx, null, ['type' => 'receipt', 'supplier' => ['name' => 'Restaurace'], 'issueDate' => '2026-03-04', 'receivedAt' => '2026-03-04',
	'categoryId' => $cat['overhead'], 'taxDeductible' => false, 'record' => true, 'items' => [['name' => 'Večeře', 'unitPrice' => '600', 'vatRate' => 'none']]]);
$s->get(RecordReceivedPaymentHandler::class)->handle($ctx, $dinner->id, ['amount' => '600.00', 'paidOn' => '2026-03-04']);
// nezaplacený doklad v deníku není
$save->handle($ctx, null, ['supplier' => ['name' => 'Neplaceno'], 'supplierNumber' => 'X', 'record' => true, 'items' => [['name' => 'X', 'unitPrice' => '99', 'vatRate' => 'none']]]);

// pohyby bez dokladu
$categorize = $s->get(CategorizeBankTransactionHandler::class);
$categorize->handle($ctx, $s->bankTransaction($ctx, $main, '2026-03-08', '-3000.00', '1234'), ['categoryId' => $cat['insurance_social']]);
$categorize->handle($ctx, $s->bankTransaction($ctx, $main, '2026-03-09', '-2000.00'), ['categoryId' => $cat['personal_withdrawal']]);
$s->bankTransaction($ctx, $savings, '2026-03-10', '5000.00', null, '670100-2212345678', '6210');
$categorize->handle($ctx, $s->bankTransaction($ctx, $main, '2026-03-10', '-5000.00', null, '2900692638', '2010'), ['categoryId' => $cat['transfer']]);
$s->bankTransaction($ctx, $main, '2026-03-12', '700.00', null, null, null, 'Neznámá platba');
$s->bankTransaction($ctx, $main, '2026-04-02', '-50.00'); // jiný měsíc

$journal = $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2026, 'month' => 3]);
$t = $journal->totals;
Assert::same(['5000.00', '0.00', '1210.00', '5600.00', '0.00', '3790.00', 1, '700.00'],
	[$t->incomeTaxable, $t->incomeNonTaxable, $t->expenseTaxable, $t->expenseNonTaxable, $t->transfer, $t->taxableResult, $t->uncategorizedCount, $t->uncategorizedAmount]);
// rozpočítaná úhrada faktury: 2 řádky
$invoiceRows = array_values(array_filter($journal->rows, fn($r) => $r->documentId === $invoice->id));
Assert::same([['Prodej služeb', '4000.00'], ['Prodej zboží', '1000.00']], array_map(fn($r) => [$r->categoryName, $r->incomeTaxable], $invoiceRows));
// reprezentace přepsaná na nedaňovou, převod jako průběžná položka (obě strany)
Assert::same('600.00', array_values(array_filter($journal->rows, fn($r) => $r->documentId === $dinner->id))[0]->expenseNonTaxable);
$transfers = array_map(fn($r) => $r->transfer, array_values(array_filter($journal->rows, fn($r) => $r->taxTreatment === 'transfer')));
sort($transfers);
Assert::same(['-5000.00', '5000.00'], $transfers);
// chronologicky, filtr kategorie a účtu
Assert::same('2026-03-03', $journal->rows[0]->date);
Assert::count(1, $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2026, 'month' => 3, 'categoryId' => $cat['software']])->rows);
Assert::count(1, $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2026, 'month' => 3, 'bankAccountId' => $savings])->rows);

// statistika roku: kategorie s podílem, měsíce, bez převodů a pohybů k zařazení
$stats = $s->get(IncomeExpenseStatsQuery::class)->handle($ctx, ['year' => 2026]);
$lines = array_map(fn($l) => [$l->direction, $l->name, $l->amount, $l->share], $stats->categories);
Assert::same([
	['expense', 'Sociální pojištění OSVČ', '3000.00', '44.1'],
	['expense', 'Osobní výběr', '2000.00', '29.4'],
	['expense', 'Software a služby online', '1210.00', '17.8'],
	['expense', 'Provozní režie', '600.00', '8.8'],
	['income', 'Prodej služeb', '4000.00', '80.0'],
	['income', 'Prodej zboží', '1000.00', '20.0'],
], $lines);
Assert::same(['5000.00', '6810.00'], [$stats->months[2]->income, $stats->months[2]->expense]);
Assert::same('0.00', $stats->months[3]->income);

// CSV: středník, desetinná čárka, součty
$csv = $s->get(CashJournalQuery::class)->csv($ctx, ['year' => 2026, 'month' => 3]);
Assert::same('penezni-denik-2026-03-01-2026-03-31.csv', $csv->filename);
Assert::contains('Datum;Doklad;"Číslo dodavatele"', $csv->content);
Assert::contains('Celkem;;;;;;5000,00;0,00;1210,00;5600,00;0,00;;700,00', $csv->content);

// Daňový přehled: skutečné daňové výdaje informativně (k datu přehledu)
Assert::same('1210.00', $s->get(App\Application\Tax\GetTaxOverviewQuery::class)->handle($ctx, 2026)->actualExpenses);

// CSV injection: text z výpisu / dokladu začínající znakem vzorce dostane apostrof, ostatní beze změny
Assert::same("'=HYPERLINK(\"https://evil\";\"klik\")", App\Application\Finance\CashJournalQuery::csvText('=HYPERLINK("https://evil";"klik")'));
foreach (['+1', '-2', '@SUM(A1)', "\tx", "\rx"] as $formula) {
	Assert::same("'" . $formula, App\Application\Finance\CashJournalQuery::csvText($formula));
}
Assert::same('Kavárna U Rohu', App\Application\Finance\CashJournalQuery::csvText('Kavárna U Rohu'));
Assert::same('', App\Application\Finance\CashJournalQuery::csvText(''));
