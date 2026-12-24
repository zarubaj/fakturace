<?php

/**
 * Izolace tenantů: dva účty vidí jen svá data; kontakty sdílené mezi firmami jednoho účtu; číslování per firma;
 * cizí companyId v cestě REST/MCP = 404 už v adaptéru (i u služby, která by firmu sama neověřila).
 */

declare(strict_types=1);

use App\Application\Company\CreateCompanyHandler;
use App\Application\Contact\ListContactsQuery;
use App\Application\Expense\CheckReceivedSupplierQuery;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');

$a = $s->newTenant('Firma A');
$b = $s->newTenant('Firma B');

// kontakt firmy A je vidět i v druhé firmě téhož účtu, jiný účet ho nevidí
$contactId = $s->contact($a, 'Sdílený odběratel');
$a2 = $a->withCompany($s->get(CreateCompanyHandler::class)->handle($a, ['name' => 'Firma A2', 'ico' => '11223344'])->id);
$s->bankAccount($a2);
Assert::same(['Sdílený odběratel'], array_map(fn($c) => $c->name, $s->get(ListContactsQuery::class)->handle($a2)->items));
Assert::same([], $s->get(ListContactsQuery::class)->handle($b)->items);
Assert::exception(fn() => $s->get(ListContactsQuery::class)->get($b, $contactId), NotFound::class);
// cizí kontakt na faktuře = chyba pole
Assert::exception(fn() => $s->draft($b, ['contactId' => $contactId]), App\Application\Shared\ValidationFailed::class);

// faktury: číslování per firma, cizí doklad 404 (i přes cizí companyId)
$invA = $s->issued($a);
$invB = $s->issued($b);
Assert::same('2611000001', $invA->number);
Assert::same('2611000001', $invB->number);
Assert::same('2611000001', $s->issued($a2)->number);
Assert::exception(fn() => $s->get(GetInvoiceQuery::class)->handle($b, $invA->id), NotFound::class);
Assert::exception(fn() => $s->get(GetInvoiceQuery::class)->handle($a2, $invA->id), NotFound::class);
Assert::exception(fn() => $s->get(GetInvoiceQuery::class)->handle($b->withCompany($a->companyId()), $invA->id), NotFound::class);
Assert::exception(fn() => $s->get(RecordPaymentHandler::class)->handle($b, $invA->id, ['amount' => '1']), NotFound::class);
Assert::same([$invB->id], array_map(fn($i) => $i->id, $s->get(ListInvoicesQuery::class)->handle($b)->items));
Assert::exception(fn() => $s->get(ListNumberSeriesQuery::class)->handle($b->withCompany($a->companyId())), NotFound::class);

// přijatý doklad: kontrola dodavatele (registr DPH) přes cizí companyId = 404
$receivedA = $s->get(SaveReceivedDocumentHandler::class)->handle($a, null, ['attachments' => [['filename' => 'scan.pdf', 'content' => base64_encode('%PDF-1.4 test')]]]);
Assert::same('not_payer_company', $s->get(CheckReceivedSupplierQuery::class)->handle($a, $receivedA->id)->skipped);
Assert::exception(fn() => $s->get(CheckReceivedSupplierQuery::class)->handle($b->withCompany($a->companyId()), $receivedA->id), NotFound::class);

// REST: token účtu B s companyId firmy A → 404 v adaptéru (stejně pro čtení i zápis), vlastní firma 200
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$tokenB = $oauth->clientCredentialsToken($b);
$cidA = $a->companyId();
Assert::same(404, $http->rest('GET', "/companies/$cidA/received-documents/{$receivedA->id}/supplier-check", $tokenB)['status']);
Assert::same(404, $http->rest('GET', "/companies/$cidA/invoices", $tokenB)['status']);
Assert::same(404, $http->rest('GET', '/companies/999999/invoices', $tokenB)['status']);
Assert::same(200, $http->rest('GET', '/companies/' . $b->companyId() . '/invoices', $tokenB)['status']);
