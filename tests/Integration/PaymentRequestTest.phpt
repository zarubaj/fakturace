<?php

/**
 * Výzva k úhradě: výchozí řada VU {YY}31{NNNNNN} s vlastním číslem a VS, výzva bez DUZP, období
 * plnění (validace, DTO, PDF), PDF „Výzva k úhradě“ s textem „Toto není daňový doklad“, oddělení od faktur (služby
 * faktur výzvu nevidí, seznamy se nemíchají), řada jiného typu odmítnuta, úprava vystavené, smazání konceptu,
 * kontrakt REST operací *_payment_request.
 */

declare(strict_types=1);

use App\Application\Invoice\DeleteInvoiceHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 09:00:00');
$ctx = $s->newTenant('Jana Předplatná');
$request = IssuedDocumentKind::PaymentRequest;

// výchozí řady: faktury FV i výzvy VU
$series = [];
foreach ($s->get(ListNumberSeriesQuery::class)->handle($ctx) as $item) {
	$series[$item->documentType] = $item;
}
Assert::same(['VU', '{YY}31{NNNNNN}'], [$series['proforma']->code, $series['proforma']->format]);

// koncept a vystavení: číslo a VS z řady VU, bez DUZP, s obdobím plnění
$draft = $s->paymentRequestDraft($ctx, ['periodFrom' => '2026-04-01', 'periodTo' => '2026-04-30']);
Assert::same(['proforma', 'draft', $series['proforma']->id], [$draft->type, $draft->status, $draft->numberSeriesId]);
$issued = $s->get(IssueInvoiceHandler::class)->handle($ctx, $draft->id, null, $request);
Assert::same(['2631000001', '2631000001', null], [$issued->number, $issued->variableSymbol, $issued->taxableSupplyDate]);
Assert::same(['2026-04-01', '2026-04-30'], [$issued->periodFrom, $issued->periodTo]);
Assert::true($s->get(GetInvoiceQuery::class)->verifyIntegrity($ctx, $issued->id, $request));

// faktura ve stejném měsíci číslo z řady FV, VS se nepotkají
$invoice = $s->issued($ctx);
Assert::same(['2611000001', '2026-03-10'], [$invoice->number, $invoice->taxableSupplyDate]);

// služby faktur výzvu nevidí, seznamy se nemíchají
Assert::exception(static fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $issued->id), NotFound::class);
Assert::exception(static fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $invoice->id, $request), NotFound::class);
Assert::exception(static fn() => $s->get(IssueInvoiceHandler::class)->handle($ctx, $s->paymentRequestDraft($ctx)->id), NotFound::class);
Assert::same([$invoice->id], array_map(static fn($i) => $i->id, $s->get(ListInvoicesQuery::class)->handle($ctx)->items));
$requests = $s->get(ListInvoicesQuery::class)->handle($ctx, [], $request)->items;
Assert::count(2, $requests);
Assert::same(['proforma'], array_values(array_unique(array_map(static fn($i) => $i->type, $requests))));

// řada jiného typu, neúplné a obrácené období
$fieldErrors = static function (callable $fn): array {
	$e = Assert::exception($fn, ValidationFailed::class);
	return array_map(static fn($f) => [$f->field, $f->code], $e->errors);
};
Assert::same([['seriesId', 'series_type_mismatch']], $fieldErrors(static fn() => $s->paymentRequestDraft($ctx, ['seriesId' => $series['invoice']->id])));
Assert::same([['seriesId', 'series_type_mismatch']], $fieldErrors(static fn() => $s->draft($ctx, ['seriesId' => $series['proforma']->id])));
Assert::same([['periodTo', 'required']], $fieldErrors(static fn() => $s->paymentRequestDraft($ctx, ['periodFrom' => '2026-04-01'])));
Assert::same([['periodTo', 'period_reversed']], $fieldErrors(static fn() => $s->paymentRequestDraft($ctx, ['periodFrom' => '2026-04-30', 'periodTo' => '2026-04-01'])));

// číselné řady: řadu VU jde upravit (typ zůstává), nová řada výzev s formátem faktur koliduje (VS by se pletly)
$save = $s->get(App\Application\NumberSeries\SaveNumberSeriesHandler::class);
$renamed = $save->handle($ctx, $series['proforma']->id, ['code' => 'VU', 'name' => 'Výzvy', 'format' => '{YY}31{NNNNNN}', 'resetPeriod' => 'year', 'documentType' => 'proforma', 'isDefault' => true]);
Assert::same(['proforma', 'Výzvy'], [$renamed->documentType, $renamed->name]);
Assert::same([['format', 'number_series.format.collision']], $fieldErrors(static fn() => $save->handle($ctx, null,
	['code' => 'VX', 'name' => 'Kolize', 'format' => '{YY}11{NNNNNN}', 'resetPeriod' => 'year', 'documentType' => 'proforma'])));

// PDF výzvy
$pdf = $s->get(GetInvoicePdfQuery::class)->handle($ctx, $issued->id, $request);
Assert::same('vyzva-k-uhrade-2631000001.pdf', $pdf->filename);
$file = tempnam(sys_get_temp_dir(), 'pdf');
file_put_contents($file, $pdf->content);
$text = (string) preg_replace('~[ \x{00A0}]+~u', ' ', (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -'));
unlink($file);
foreach (['Výzva k úhradě 2631000001', 'OBDOBÍ PLNĚNÍ', '1. 4. 2026 – 30. 4. 2026', 'Toto není daňový doklad.', 'Po připsání platby vystavíme fakturu.', 'Variabilní symbol 2631000001'] as $needle) {
	Assert::contains($needle, $text);
}
Assert::notContains('DUZP', $text);
Assert::notContains('Faktura', $text);

// úprava vystavené neodeslané výzvy (nové PDF a hash), smazání konceptu
$edited = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $issued->id, [
	'customer' => ['name' => 'Nový odběratel', 'city' => 'Praha'], 'issueDate' => '2026-03-10',
	'items' => [['name' => 'Předplatné duben', 'unitPrice' => '3500']],
], $request);
Assert::same(['3500.00', null, null], [$edited->total, $edited->periodFrom, $edited->taxableSupplyDate]);
Assert::notSame($issued->contentHash, $edited->contentHash);
$drafted = $s->paymentRequestDraft($ctx);
$s->get(DeleteInvoiceHandler::class)->handle($ctx, $drafted->id, $request);
Assert::exception(static fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $drafted->id, $request), NotFound::class);

// REST: create → issue → get, výzva přes operace faktur není vidět; OpenAPI
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$base = "/companies/{$ctx->companyId()}/payment-requests";
$created = $http->rest('POST', $base, $token, ['customer' => ['name' => 'API odběratel'], 'items' => [['name' => 'Roční licence', 'unitPrice' => '12000']],
	'periodFrom' => '2026-04-01', 'periodTo' => '2027-03-31']);
Assert::same(201, $created['status'], $created['body']);
Assert::same(['proforma', 'draft'], [$created['json']['type'], $created['json']['status']]);
$id = $created['json']['id'];
$issuedApi = $http->rest('POST', "$base/$id/issue", $token, [], ['Idempotency-Key' => 'pr-issue-1']);
Assert::same(200, $issuedApi['status'], $issuedApi['body']);
Assert::same('2631000002', $issuedApi['json']['number']);
Assert::same(200, $http->rest('GET', "$base/$id", $token)['status']);
Assert::same(404, $http->rest('GET', "/companies/{$ctx->companyId()}/invoices/$id", $token)['status']);
Assert::same(404, $http->rest('GET', "$base/{$invoice->id}", $token)['status']);
$list = $http->rest('GET', $base, $token);
Assert::same(200, $list['status']);
Assert::same(['proforma'], array_values(array_unique(array_column($list['json']['items'], 'type'))));
$openapi = $http->rest('GET', '/openapi.json', null)['json'];
Assert::true(isset($openapi['paths']['/api/v1/companies/{companyId}/payment-requests/{id}/issue']['post']));
