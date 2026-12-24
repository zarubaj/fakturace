<?php

/** Import přijatých faktur z ISDOC: odběratel = firma, dodavatel → kontakt s účtem, DPH po položkách, řada PF, ISDOC v příloze, duplicita. */

declare(strict_types=1);

use App\Application\Contact\ListContactsQuery;
use App\Application\DocumentImport\ImportDocumentsHandler;
use App\Application\Expense\DocumentAttachmentsHandler;
use App\Application\Expense\GetReceivedDocumentQuery;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Model\Audit\AuditChannel;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 10:00:00');
$ctx = $s->newTenant('Jana Testovací'); // IČO 12345678 = odběratel ve fixtuře
$content = (string) file_get_contents(__DIR__ . '/../Fixtures/isdoc/prijata-faktura-dph.isdoc');
$input = ['files' => [['filename' => 'prijata-faktura-dph.isdoc', 'content' => base64_encode($content)]], 'direction' => 'received'];
$import = $s->get(ImportDocumentsHandler::class);

$preview = $import->handle($ctx, ['dryRun' => true] + $input);
Assert::same('ready', $preview->documents[0]->status);
Assert::same('Ukázkový obchod s.r.o.', $preview->documents[0]->customerName); // u přijatých = dodavatel
Assert::same('new', $preview->documents[0]->contact);

$result = $import->handle($ctx, $input);
Assert::same(1, $result->importedCount);
$doc = $s->get(GetReceivedDocumentQuery::class)->handle($ctx, (int) $result->documents[0]->documentId);
Assert::same(['invoice', 'issued', '2621000001', '2026-0815'], [$doc->type, $doc->status, $doc->number, $doc->supplierNumber]);
Assert::same(['5499.00', '1109.79', '6608.79'], [$doc->subtotal, $doc->vatTotal, $doc->total]);
Assert::null($doc->declaredTotalDifference);
Assert::same(['2026-02-26', '2026-02-25', '2026-03-01', '2026-03-12'], [$doc->issueDate, $doc->taxableSupplyDate, $doc->receivedAt, $doc->dueDate]);
Assert::same('20260815', $doc->variableSymbol);
Assert::same('2800000000/2010', $doc->supplierBank->formatted());
Assert::same('2026-03', $doc->vatDeductionPeriod);
// původní ISDOC jako příloha
Assert::count(1, $doc->attachments);
Assert::same($content, $s->get(DocumentAttachmentsHandler::class)->download($ctx, $doc->id, $doc->attachments[0]->id)->content);
// nový kontakt dodavatele i s bankovním účtem
$contact = $s->get(ListContactsQuery::class)->get($ctx, (int) $doc->contactId);
Assert::same(['12345679', '2800000000/2010'], [$contact->ico, $contact->bankAccounts[0]->formatted]);

// opakovaný import = duplicita (IČO dodavatele + číslo dodavatele)
Assert::same('duplicate', $import->handle($ctx, ['dryRun' => true] + $input)->documents[0]->status);

// scope expenses:write (ne invoices:write)
$token = static fn(array $scopes) => new TenantContext($ctx->accountId, $ctx->userId, $ctx->companyId(), AuditChannel::Api, 'client', $scopes);
Assert::exception(fn() => $import->handle($token(['invoices:write']), ['dryRun' => true] + $input), Forbidden::class);
Assert::same('duplicate', $import->handle($token(['expenses:write']), ['dryRun' => true] + $input)->documents[0]->status);
