<?php

/**
 * Výzvy mimo reporty (ADR 0008): výzva k úhradě ani její platby – uhrazená i částečně uhrazená, bez faktury – se
 * neobjeví v peněžním deníku (řádky, součty, CSV), statistice příjmů a výdajů, Daňovém přehledu (příjmy, obrat,
 * seznam let) ani na přehledu (součty, poslední doklady). Každý nový report sem patří také.
 *
 * Výzvy vznikají a hradí se službami výzev; automatické vystavení faktury je vypnuté, aby uhrazené výzvy zůstaly
 * bez faktury (s fakturou se příjem projeví u ní – PaymentRequestSettlementTest).
 */

declare(strict_types=1);

use App\Application\Finance\CashJournalQuery;
use App\Application\Finance\IncomeExpenseStatsQuery;
use App\Application\Invoice\DashboardQuery;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\SaveProformaSettingsHandler;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Application\Tax\ListTaxYearsQuery;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$pay = static fn($ctx, int $id, string $amount, string $paidOn, int $account, IssuedDocumentKind $kind = IssuedDocumentKind::PaymentRequest) => $s->get(RecordPaymentHandler::class)
	->handle($ctx, $id, ['amount' => $amount, 'paidOn' => $paidOn, 'bankAccountId' => $account], $kind);

$s->clock()->set('2025-12-10 10:00:00');
$ctx = $s->newTenant('Výzvy OSVČ');
$account = $s->bankAccount($ctx);
$s->get(SaveProformaSettingsHandler::class)->handle($ctx, ['autoInvoice' => false]);

// výzva z prosince 2025 uhrazená v prosinci – rok 2025 se nesmí objevit v seznamu let Daňového přehledu
$old = $s->issuedPaymentRequest($ctx, ['issueDate' => '2025-12-10', 'items' => [['name' => 'Předplatné 2026', 'unitPrice' => '7000']]]);
Assert::true($pay($ctx, $old->id, '7000.00', '2025-12-15', $account)->awaitsInvoice());

$s->clock()->set('2026-03-20 12:00:00');
// účetní základ: faktura 5 000 uhrazená v březnu
$invoice = $s->issued($ctx, ['issueDate' => '2026-03-02', 'items' => [['name' => 'Vývoj', 'unitPrice' => '5000']]]);
$pay($ctx, $invoice->id, '5000.00', '2026-03-05', $account, IssuedDocumentKind::Invoice);
// výzva uhrazená celá a výzva uhrazená částečně, obě bez faktury
$paid = $s->issuedPaymentRequest($ctx, ['issueDate' => '2026-03-03', 'items' => [['name' => 'Předplatné březen', 'unitPrice' => '3000']]]);
$pay($ctx, $paid->id, '3000.00', '2026-03-06', $account);
$partial = $s->issuedPaymentRequest($ctx, ['issueDate' => '2026-03-04', 'items' => [['name' => 'Předplatné Q2', 'unitPrice' => '9000']]]);
$pay($ctx, $partial->id, '1000.00', '2026-03-07', $account);
// nezaplacená výzva po splatnosti (nesmí do „nezaplaceno“ ani „po splatnosti“)
$unpaid = $s->issuedPaymentRequest($ctx, ['issueDate' => '2026-02-01', 'dueDate' => '2026-02-15', 'items' => [['name' => 'Předplatné únor', 'unitPrice' => '4000']]]);
$proformas = [$old->id, $paid->id, $partial->id, $unpaid->id];

// peněžní deník: jen faktura
$journal = $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2026, 'month' => 3]);
Assert::same('5000.00', $journal->totals->incomeTaxable);
Assert::same('0.00', $journal->totals->incomeNonTaxable);
Assert::same(0, $journal->totals->uncategorizedCount);
Assert::same([], array_values(array_filter($journal->rows, static fn($r) => in_array($r->documentId, $proformas, true))));
Assert::same([], $s->get(CashJournalQuery::class)->handle($ctx, ['year' => 2025, 'month' => 12])->rows);
$csv = $s->get(CashJournalQuery::class)->csv($ctx, ['year' => 2026, 'month' => 3]);
Assert::notContains('Předplatné', $csv->content);
Assert::contains('Celkem;;;;;;5000,00;', $csv->content);

// statistika příjmů a výdajů
$stats = $s->get(IncomeExpenseStatsQuery::class)->handle($ctx, ['year' => 2026]);
Assert::same('5000.00', $stats->months[2]->income);
Assert::same([['income', '5000.00']], array_map(static fn($l) => [$l->direction, $l->amount], $stats->categories));

// Daňový přehled: příjmy, obrat, roky
$overview = $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2026);
Assert::same('5000.00', $overview->income);
Assert::same('5000.00', $overview->turnover);
Assert::same('0.00', $s->get(GetTaxOverviewQuery::class)->handle($ctx, 2025)->income);
Assert::same([2026], array_map(static fn($y) => $y->year, $s->get(ListTaxYearsQuery::class)->handle($ctx)));

// přehled: součty jen z faktury, výzvy nejsou mezi posledními doklady
$dashboard = $s->get(DashboardQuery::class)->handle($ctx);
Assert::same(['5000.00', '0.00', '0.00', 1], [$dashboard['issued'], $dashboard['unpaid'], $dashboard['overdue'], $dashboard['unsent']]);
Assert::same([$invoice->id], array_map(static fn($d) => $d->id, $dashboard['recent']));
