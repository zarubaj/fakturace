<?php

/**
 * Přehled DPH: výstup po sazbách podle DUZP, služby do EU (souhrnné
 * hlášení), samovyměření, odpočet podle období odpočtu, výsledek, kontrolní hlášení A.4 / A.5 a B.2 / B.3 podle
 * limitu 10 000 Kč, čtvrtletí, opravný doklad snižuje výstup, stornované doklady a jiné období se nepočítají, REST.
 */

declare(strict_types=1);

use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Shared\ValidationFailed;
use App\Application\Vat\GetVatSummaryQuery;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-20 10:00:00');
$ctx = $s->newTenant('Věra Výkazová');
$s->vatPayerSince($ctx, '2026-01-01');
$summary = $s->get(GetVatSummaryQuery::class);

$big = $s->issued($ctx, ['customer' => ['name' => 'Plátce s.r.o.', 'dic' => 'CZ12345679'], 'items' => [['name' => 'Vývoj', 'unitPrice' => '10000']]]);
$s->issued($ctx, ['items' => [['name' => 'Kniha', 'unitPrice' => '500', 'vatRate' => '12']]]);
$s->issued($ctx, ['customer' => ['name' => 'Kunde GmbH', 'country' => 'DE', 'dic' => 'DE123456789'], 'items' => [['name' => 'Konzultace', 'unitPrice' => '2000']]]);
$s->issued($ctx, ['issueDate' => '2026-02-10', 'items' => [['name' => 'Únor', 'unitPrice' => '7777']]]); // jiné období
$cancelled = $s->issued($ctx, ['items' => [['name' => 'Storno', 'unitPrice' => '3000']]]);
$s->get(CancelInvoiceHandler::class)->handle($ctx, $cancelled->id, 'chyba');
$save = $s->get(SaveReceivedDocumentHandler::class);
$received = ['supplierNumber' => 'P-1', 'issueDate' => '2026-03-05', 'taxableSupplyDate' => '2026-03-05', 'receivedAt' => '2026-03-05', 'record' => true];
$save->handle($ctx, null, $received + ['supplier' => ['name' => 'Dodavatel', 'dic' => 'CZ12345679'], 'items' => [['name' => 'Materiál', 'unitPrice' => '1000', 'vatRate' => '21']]]);
$save->handle($ctx, null, ['supplierNumber' => 'P-2', 'reverseCharge' => true, 'supplier' => ['name' => 'Foreign Ltd.', 'country' => 'IE']] + $received + ['items' => [['name' => 'Hosting', 'unitPrice' => '1000', 'vatRate' => '21']]]);

$r = $summary->handle($ctx, ['period' => '2026-03']);
Assert::same(['2026-03-01', '2026-03-31', 'payer', 'month'], [$r->from, $r->to, $r->status, $r->taxPeriod]);
Assert::same([['21', '10000.00', '2100.00'], ['12', '500.00', '60.00']], array_map(static fn($l) => [$l->rate, $l->base, $l->vat], $r->outputs));
Assert::same(['2000.00', '0.00', '0.00'], [$r->euServices, $r->outsideScope, $r->exempt]);
Assert::same([['21', '1000.00', '210.00']], array_map(static fn($l) => [$l->rate, $l->base, $l->vat], $r->selfAssessed));
Assert::same([['21', '2000.00', '420.00']], array_map(static fn($l) => [$l->rate, $l->base, $l->vat], $r->deductions));
Assert::same(['2370.00', '420.00', '1950.00'], [$r->outputVat, $r->deductionVat, $r->result]);
Assert::same([['DE123456789', '3', '2000.00']], array_map(static fn($e) => [$e->dic, $e->code, $e->value], $r->euSales));
Assert::same([[$big->number, 'CZ12345679', '10000.00', '2100.00']], array_map(static fn($d) => [$d->number, $d->dic, $d->base, $d->vat], $r->khA4));
Assert::same([['12', '500.00', '60.00']], array_map(static fn($l) => [$l->rate, $l->base, $l->vat], $r->khA5));
Assert::same([], $r->khB2); // 1 210 Kč pod limitem
Assert::same([['21', '1000.00', '210.00']], array_map(static fn($l) => [$l->rate, $l->base, $l->vat], $r->khB3));

// čtvrtletí zahrne i únor; opravný doklad sníží výstup
$q = $summary->handle($ctx, ['period' => '2026-Q1']);
Assert::same(['2026-01-01', '2026-03-31', '17777.00'], [$q->from, $q->to, $q->outputs[0]->base]);
$s->get(App\Application\Invoice\MarkInvoiceSentHandler::class)->handle($ctx, $big->id);
$corr = $s->get(App\Application\Invoice\CreateCorrectionDraftHandler::class)->handle($ctx, $big->id, ['reason' => 'Zrušení']);
$s->get(App\Application\Invoice\IssueInvoiceHandler::class)->handle($ctx, $corr->id, null, App\Application\Invoice\IssuedDocumentKind::Correction);
Assert::same('0.00', $summary->handle($ctx, ['period' => '2026-03'])->outputs[0]->base);
Assert::same([], $summary->handle($ctx, ['period' => '2026-04'])->outputs); // jiné období prázdné
Assert::exception(fn() => $summary->handle($ctx, ['period' => '2026-13']), ValidationFailed::class);

// REST
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$rest = $http->rest('GET', "/companies/{$ctx->companyId()}/vat-summary?period=2026-Q1", $token);
Assert::same([200, '2026-Q1'], [$rest['status'], $rest['json']['period']]);
