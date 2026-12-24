<?php

/**
 * Migrace vydaných faktur (ISDOC) nad DB: náhled bez zápisu, import ZIP exportu (doklady vystavené s původním
 * číslem, snapshoty ze zdroje, zaokrouhlení, kontakty nalezené i založené, navázání číselné řady, původní soubor),
 * chyby jednotlivých dokladů (cizí dodavatel, dobropis), duplicity při opakování, neměnnost, platby, PDF,
 * izolace tenantů, scopes a kontrakt REST/MCP. Fixtures jsou vymyšlené.
 */

declare(strict_types=1);

use App\Application\Contact\ListContactsQuery;
use App\Application\Contact\SaveContactHandler;
use App\Application\DocumentImport\ImportDocumentsHandler;
use App\Application\DocumentImport\ListDocumentImportsQuery;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\GetInvoiceSourceQuery;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Audit\AuditChannel;
use App\Model\Document\DocumentNotEditable;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$dir = __DIR__ . '/../Fixtures/isdoc/';
$file = static fn(string $name): array => ['filename' => $name, 'content' => base64_encode((string) file_get_contents($dir . $name))];
$import = static fn(TenantContext $ctx, array $in) => $s->get(ImportDocumentsHandler::class)->handle($ctx, $in);
$invoice = static fn(TenantContext $ctx, int $id) => $s->get(GetInvoiceQuery::class)->handle($ctx, $id);
$files = [$file('export.zip'), $file('cizi-dodavatel.isdoc'), $file('dobropis-2511000043.isdoc')];

$s->clock()->set('2026-03-01 10:00:00');
$ctx = $s->newTenant('Jana Testovací'); // IČO 12345678 = dodavatel ve fixtures, účet 670100-2212345678/6210
$acmeId = $s->get(SaveContactHandler::class)->handle($ctx, null, ['name' => 'ACME a.s. (starý název)', 'ico' => '27082440', 'city' => 'Praha'])->id;
$contactCount = static fn(TenantContext $ctx): int => $s->get(ListContactsQuery::class)->handle($ctx, ['limit' => 100])->total;

// náhled: nic se neuloží
$preview = $import($ctx, ['files' => $files, 'dryRun' => true]);
Assert::true($preview->dryRun);
Assert::null($preview->importId);
Assert::same([3, 0, 0, 2, 2], [$preview->readyCount, $preview->importedCount, $preview->duplicateCount, $preview->failedCount, $preview->newContactCount]);
$rows = array_map(static fn($d) => [$d->filename, $d->status, $d->number, $d->total, $d->contact, $d->numberSeriesName, $d->errorCode], $preview->documents);
Assert::same([
	['export.zip/faktury/2511000041.isdoc', 'ready', '2511000041', '18450.50', 'existing', 'Faktury vydané', null],
	['export.zip/faktury/2511000042.isdoc', 'ready', '2511000042', '2251.00', 'new', 'Faktury vydané', null],
	['export.zip/faktury/FV-2024-0107.isdoc', 'ready', 'FV-2024-0107', '5000.00', 'new', null, null],
	['cizi-dodavatel.isdoc', 'error', '2025-555', '100.00', null, null, 'import.document.supplier_mismatch'],
	['dobropis-2511000043.isdoc', 'error', '2511000043', '-1000.00', null, null, 'import.document.kind_credit_note'],
], $rows);
Assert::same(['name' => 'Cizí firma s.r.o.', 'ico' => '99999999'], $preview->documents[3]->errorParams);
Assert::same(0, $s->get(ListInvoicesQuery::class)->handle($ctx)->total);
Assert::same(1, $contactCount($ctx));
Assert::same([], $s->get(ListDocumentImportsQuery::class)->handle($ctx));

// import
$s->clock()->set('2026-03-02 09:30:00');
$r = $import($ctx, ['files' => $files]);
Assert::false($r->dryRun);
Assert::notNull($r->importId);
Assert::same([0, 3, 0, 2, 2], [$r->readyCount, $r->importedCount, $r->duplicateCount, $r->failedCount, $r->newContactCount]);
Assert::same(['imported', 'imported', 'imported', 'error', 'error'], array_map(static fn($d) => $d->status, $r->documents));
Assert::same(3, $contactCount($ctx));
$history = $s->get(ListDocumentImportsQuery::class)->handle($ctx);
Assert::same([[$r->importId, 'issued', 'isdoc', 'export.zip, cizi-dodavatel.isdoc, dobropis-2511000043.isdoc', 5, 3, 0, 2, 'Jana Testovací']],
	array_map(static fn($i) => [$i->id, $i->direction, $i->format, $i->filename, $i->documentCount, $i->importedCount, $i->duplicateCount, $i->failedCount, $i->createdBy], $history));

// A: převod, existující kontakt (snapshot ze zdroje, ne z kontaktu), banka firmy podle čísla účtu, řada
$a = $invoice($ctx, (int) $r->documents[0]->documentId);
Assert::same(['issued', 'unpaid', '2511000041', '2511000041', '0308', '2025-11-03', '2025-11-03', '2025-11-17'],
	[$a->status, $a->paymentStatus, $a->number, $a->variableSymbol, $a->constantSymbol, $a->issueDate, $a->taxableSupplyDate, $a->dueDate]);
Assert::same(['18450.50', '18450.50', '0.00', '0.00', 'none'], [$a->total, $a->subtotal, $a->vatTotal, $a->roundingAdjustment, $a->rounding]);
Assert::same([$acmeId, 'ACME s.r.o.', 'CZ27082440', 'Na Příkopě 1', '110 00'], [$a->contactId, $a->customer->name, $a->customer->dic, $a->customer->street, $a->customer->zip]);
Assert::same(['Jana Testovací', '12345678', '670100-2212345678', '6210'], [$a->supplier->party->name, $a->supplier->party->ico, $a->supplier->bankAccountNumber, $a->supplier->bankCode]);
Assert::same('transfer', $a->paymentMethodCode);
Assert::notNull($a->bankAccountId);
Assert::notNull($a->numberSeriesId);
Assert::same([['Vývoj e-shopu', '12', 'h', '1500.00', '18000.00'], ['Hosting 11/2025', '1', 'ks', '450.50', '450.50']],
	array_map(static fn($i) => [$i->name, $i->quantity, $i->unit, $i->unitPrice, $i->lineTotal], $a->items));
Assert::same('Fakturujeme Vám vývoj e-shopu podle objednávky č. 17.', $a->noteBefore);
Assert::same([$r->importId, 'isdoc', '2511000041.isdoc'], [$a->importId, $a->importFormat, $a->sourceFilename]);
Assert::same('2026-03-02T09:30:00+01:00', $a->issuedAt);
Assert::match('%h%', (string) $a->contentHash);
Assert::null($a->pdfFileId); // PDF se vykreslí na vyžádání ze snapshotu

// B: hotovost se zaokrouhlením na celé Kč, nový kontakt; C: číslo jiného systému bez řady, odběratel bez IČO
$b = $invoice($ctx, (int) $r->documents[1]->documentId);
Assert::same(['2251.00', '2250.75', '0.25', 'whole_currency', 'cash', null], [$b->total, $b->subtotal, $b->roundingAdjustment, $b->rounding, $b->paymentMethodCode, $b->bankAccountId]);
Assert::same(['Kavárna Na Rohu', '01234567'], [$b->customer->name, $b->customer->ico]);
Assert::notNull($b->contactId);
$c = $invoice($ctx, (int) $r->documents[2]->documentId);
Assert::same(['FV-2024-0107', '20240107', null, 'Jan Novák'], [$c->number, $c->variableSymbol, $c->numberSeriesId, $c->customer->name]);

// původní soubor, PDF, integrita
Assert::same((string) file_get_contents($dir . '2511000041.isdoc'), $s->get(GetInvoiceSourceQuery::class)->handle($ctx, $a->id)->content);
$pdf = $s->get(GetInvoicePdfQuery::class)->handle($ctx, $a->id);
Assert::true(str_starts_with($pdf->content, '%PDF'));
Assert::false($pdf->preview);
$conn = $s->get(Doctrine\ORM\EntityManagerInterface::class)->getConnection();
$document = $s->get(App\Model\Document\DocumentRepository::class)->get($ctx->companyId(), $a->id);
Assert::true($document->verifyIntegrity());

// řada navazuje: další faktura s datem v roce 2025 dostane 2511000043
$next = $s->issued($ctx, ['issueDate' => '2025-12-31', 'dueDate' => '2026-01-14']);
Assert::same('2511000043', $next->number);

// neměnnost a platby jako u vystavené faktury
// převzatý doklad je odeslaný a zamčený – úprava bez odemknutí nejde
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $a->id, ['customer' => ['name' => 'X'], 'items' => []]), DocumentNotEditable::class);
Assert::exception(static fn() => $conn->executeStatement('UPDATE document_item SET name = ? WHERE document_id = ?', ['X', $a->id]), Doctrine\DBAL\Exception::class);
$paid = $s->get(RecordPaymentHandler::class)->handle($ctx, $b->id, ['amount' => '2251.00', 'paidOn' => '2025-12-10']);
Assert::same('paid', $paid->paymentStatus);

// odemčená převzatá faktura s číslem mimo řady (bez řady): úprava projde (výchozí řada se nedoplní, datum
// vystavení se neváže na období čítače), číslo, VS a prázdná řada zůstanou, vznikne nové PDF; řadu přidat nejde
$s->get(App\Application\Invoice\UnlockInvoiceHandler::class)->handle($ctx, $c->id);
$edit = ['contactId' => $c->contactId, 'issueDate' => '2024-02-01', 'dueDate' => '2024-02-15',
	'items' => [['name' => 'Upravená položka', 'quantity' => '1', 'unitPrice' => '5000']]];
$edited = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $c->id, $edit);
Assert::same(['FV-2024-0107', '20240107', null, '2024-02-01', 'Upravená položka'], [$edited->number, $edited->variableSymbol, $edited->numberSeriesId, $edited->issueDate, $edited->items[0]->name]);
Assert::notSame($c->pdfFileId, $edited->pdfFileId);
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $c->id, $edit + ['seriesId' => $a->numberSeriesId]),
	App\Model\Shared\DomainError::class, 'invoice.edit.immutable_field');

// opakovaný import: vše duplicitní, žádná nová dávka
$again = $import($ctx, ['files' => [$file('2511000041.isdocx'), $file('export.zip')]]);
Assert::same([0, 4, 0], [$again->importedCount, $again->duplicateCount, $again->failedCount]);
Assert::null($again->importId);
Assert::count(1, $s->get(ListDocumentImportsQuery::class)->handle($ctx));
Assert::same(3, $contactCount($ctx));

// bez zakládání kontaktů; vynucený formát
$other = $s->newTenant('Jana Testovací');
$ro = $import($other, ['files' => [$file('2511000042.isdoc')], 'createContacts' => false, 'format' => 'isdoc']);
Assert::same([1, null], [$ro->importedCount, $ro->documents[0]->contact]);
Assert::null($invoice($other, (int) $ro->documents[0]->documentId)->contactId);
Assert::same(0, $contactCount($other));

// izolace tenantů
Assert::exception(fn() => $s->get(GetInvoiceSourceQuery::class)->handle($other, $a->id), NotFound::class);
Assert::exception(fn() => $s->get(GetInvoiceSourceQuery::class)->handle($ctx, $next->id), NotFound::class); // nevznikla importem
Assert::count(1, $s->get(ListDocumentImportsQuery::class)->handle($other));

// chyby vstupu
Assert::exception(fn() => $import($ctx, ['files' => []]), ValidationFailed::class);
Assert::same('base64', Assert::exception(fn() => $import($ctx, ['files' => [['filename' => 'a.isdoc', 'content' => '***']]]), ValidationFailed::class)->errors[0]->code);
Assert::same('format', Assert::exception(fn() => $import($ctx, ['files' => [$file('2511000041.isdoc')], 'format' => 'csv']), ValidationFailed::class)->errors[0]->field);
// přijatá faktura: vlastní vydaná faktura (odběratel ve zdroji není firma) jako přijatá nejde
$wrong = $import($ctx, ['files' => [$file('2511000041.isdoc')], 'direction' => 'received', 'dryRun' => true]);
Assert::same(['error', 'import.document.customer_mismatch'], [$wrong->documents[0]->status, $wrong->documents[0]->errorCode]);
Assert::same('direction', Assert::exception(fn() => $import($ctx, ['files' => [$file('2511000041.isdoc')], 'direction' => 'sideways']), ValidationFailed::class)->errors[0]->field);
$bad = $import($ctx, ['files' => [['filename' => 'faktura.isdoc', 'content' => base64_encode('<Invoice')]], 'dryRun' => true]);
Assert::same(['error', 'import.parse.invalid_xml'], [$bad->documents[0]->status, $bad->documents[0]->errorCode]);

// scopes
$readOnly = new TenantContext($ctx->accountId, $ctx->userId, $ctx->companyId(), AuditChannel::Api, null, ['invoices:read']);
Assert::exception(fn() => $import($readOnly, ['files' => $files, 'dryRun' => true]), Forbidden::class);
Assert::count(1, $s->get(ListDocumentImportsQuery::class)->handle($readOnly));

// audit
$actions = $conn->fetchFirstColumn('SELECT action FROM audit_log WHERE account_id = ? ORDER BY id', [$ctx->accountId]);
foreach (['document_import.created', 'document.imported', 'contact.created'] as $action) {
	Assert::contains($action, $actions);
}

// REST a MCP
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$token = $oauth->clientCredentialsToken($ctx);
$cid = $ctx->companyId();
$post = $http->rest('POST', "/companies/$cid/document-imports", $token, ['files' => [$file('2511000041.isdocx')], 'dryRun' => true]);
Assert::same(201, $post['status'], $post['body']);
Assert::same([true, 1, 'duplicate'], [$post['json']['dryRun'], $post['json']['duplicateCount'], $post['json']['documents'][0]['status']]);
Assert::same(422, $http->rest('POST', "/companies/$cid/document-imports", $token, ['files' => []])['status']);
Assert::count(1, $http->rest('GET', "/companies/$cid/document-imports", $token)['json']);
$source = $http->rest('GET', "/companies/$cid/invoices/{$a->id}/source", $token);
Assert::same(200, $source['status']);
Assert::same((string) file_get_contents($dir . '2511000041.isdoc'), $source['body']);
Assert::same(404, $http->rest('GET', "/companies/$cid/invoices/{$next->id}/source", $token)['status']);
Assert::same(403, $http->rest('POST', "/companies/$cid/document-imports", $oauth->clientCredentialsToken($ctx, ['invoices:read']), ['files' => [$file('2511000041.isdoc')]])['status']);
$openapi = $http->rest('GET', '/openapi.json', null)['json'];
Assert::true(isset($openapi['paths']['/api/v1/companies/{companyId}/document-imports']['post']));
Assert::true(isset($openapi['components']['schemas']['DocumentImportResultDto']));

$init = $http->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
	'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1'],
]], $token);
$session = $init['headers']['mcp-session-id'] ?? null;
$http->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $session);
$tools = array_column($http->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $token, $session)['json']['result']['tools'], null, 'name');
foreach (['import_documents', 'list_document_imports', 'get_invoice_source'] as $tool) {
	Assert::true(isset($tools[$tool]), $tool);
}
Assert::same(['isdoc'], $tools['import_documents']['inputSchema']['properties']['format']['enum']);
$call = $http->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'import_documents',
	'arguments' => ['companyId' => $cid, 'files' => [$file('FV-2024-0107.isdoc')], 'dryRun' => true]]], $token, $session)['json']['result'];
Assert::same('duplicate', $call['structuredContent']['documents'][0]['status']);
$sourceCall = $http->mcp(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'get_invoice_source',
	'arguments' => ['companyId' => $cid, 'id' => $a->id]]], $token, $session)['json']['result'];
Assert::same('application/xml', $sourceCall['content'][1]['resource']['mimeType']);

// DPH: doklad s DPH bez registrace = vat_status_mismatch už v náhledu;
// po zadání registrace (před importem) se převezme jako daňový doklad plátce, sazby a součty sedí
$vat = $s->newTenant('Jana Testovací');
$noReg = $import($vat, ['files' => [$file('FV-DPH-2602000051.isdoc')], 'dryRun' => true])->documents[0];
Assert::same(['error', 'import.document.vat_status_mismatch'], [$noReg->status, $noReg->errorCode]);
$s->vatPayerSince($vat, '2026-01-01', 'CZ12345678');
$done = $import($vat, ['files' => [$file('FV-DPH-2602000051.isdoc')]]);
Assert::same('imported', $done->documents[0]->status, (string) $done->documents[0]->errorCode);
$v = $invoice($vat, (int) $done->documents[0]->documentId);
Assert::same(['with_vat', 'payer', '18450.50', '3834.06', '22284.56'], [$v->vatMode, $v->supplier->vatStatus, $v->subtotal, $v->vatTotal, $v->total]);
Assert::same([['21', '18000.00', '3780.00'], ['12', '450.50', '54.06']], array_map(static fn($l) => [$l->vatRate, $l->base, $l->vat], $v->vatSummary));
