<?php

/**
 * Smazání vystavené faktury (soft delete): jen poslední neodeslaná faktura řady bez plateb; číslo se uvolní a další
 * faktura ho dostane znovu; smazaný doklad zůstává v DB (audit, PDF), ale není v seznamu, součtech ani v API.
 */

declare(strict_types=1);

use App\Application\Invoice\DashboardQuery;
use App\Application\Invoice\DeleteInvoiceHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Model\Document\DocumentNotEditable;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Doctrine\DBAL\Connection;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant('Mazací s.r.o.');
$db = $s->get(Connection::class);
$delete = $s->get(DeleteInvoiceHandler::class);

$first = $s->issued($ctx);
$second = $s->issued($ctx);
Assert::same('2611000001', $first->number);
Assert::same('2611000002', $second->number);

// první není poslední → nelze; s platbou → nelze; odeslaná (zamčená) → nelze
Assert::exception(fn() => $delete->handle($ctx, $first->id), DomainError::class, 'invoice.delete.not_last');
$s->get(RecordPaymentHandler::class)->handle($ctx, $second->id, ['amount' => '100.00']);
Assert::exception(fn() => $delete->handle($ctx, $second->id), DomainError::class, 'invoice.delete.has_payments');
$paymentId = $s->get(GetInvoiceQuery::class)->handle($ctx, $second->id)->payments[0]->id;
$s->get(App\Application\Invoice\DeletePaymentHandler::class)->handle($ctx, $paymentId, $second->id);
$third = $s->issued($ctx);
$s->get(MarkInvoiceSentHandler::class)->handle($ctx, $third->id);
Assert::exception(fn() => $delete->handle($ctx, $third->id), DocumentNotEditable::class);
Assert::same('2611000003', $s->get(GetInvoiceQuery::class)->handle($ctx, $third->id)->number); // beze změny

// odemknout a smazat třetí → číslo se uvolní, další faktura dostane 2611000003
$s->get(App\Application\Invoice\UnlockInvoiceHandler::class)->handle($ctx, $third->id);
$delete->handle($ctx, $third->id);
Assert::exception(fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $third->id), NotFound::class);
$row = $db->fetchAssociative('SELECT number, deleted_number, deleted_at, pdf_file_id FROM document WHERE id = ?', [$third->id]);
Assert::null($row['number']);
Assert::same('2611000003', $row['deleted_number']);
Assert::notNull($row['deleted_at']);
Assert::notNull($row['pdf_file_id']); // PDF zůstává
Assert::same(2, (int) $db->fetchOne('SELECT last_number FROM number_series_counter WHERE number_series_id = ? AND period_key = ?', [$first->numberSeriesId, '2026']));
$list = $s->get(ListInvoicesQuery::class)->handle($ctx);
Assert::same(['2611000002', '2611000001'], array_map(fn($i) => $i->number, $list->items));
Assert::same(1, (int) $db->fetchOne("SELECT COUNT(*) FROM audit_log WHERE entity_id = ? AND action = 'document.deleted'", [$third->id]));
$fourth = $s->issued($ctx);
Assert::same('2611000003', $fourth->number);
Assert::same('30000.00', $s->get(DashboardQuery::class)->handle($ctx)['issued']); // dvě zbývající + nová, smazaná se nepočítá

// REST: DELETE 204, pak 404; koncept se maže fyzicky stejnou operací
$http = new HttpCall($s->container);
$token = new OAuthHelper($s, $http)->clientCredentialsToken($ctx);
$c = $ctx->companyId();
Assert::same(204, $http->rest('DELETE', "/companies/$c/invoices/{$fourth->id}", $token)['status']);
Assert::same(404, $http->rest('GET', "/companies/$c/invoices/{$fourth->id}", $token)['status']);
Assert::same(409, $http->rest('DELETE', "/companies/$c/invoices/{$first->id}", $token)['status']);
$draft = $s->draft($ctx);
Assert::same(204, $http->rest('DELETE', "/companies/$c/invoices/{$draft->id}", $token)['status']);
Assert::false($db->fetchOne('SELECT id FROM document WHERE id = ?', [$draft->id]));
Assert::same('2611000003', $s->issued($ctx)->number); // číslo znovu volné
