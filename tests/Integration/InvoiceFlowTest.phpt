<?php

/**
 * Základní scénář faktury nad DB: výchozí číselníky, číslování (2611000001/2, zpětné datování 2025,
 * ruční číslo 2611000050 → 51), snapshot a hash, neměnnost (409), platby 40 % / doplatek / smazání, storno.
 */

declare(strict_types=1);

use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Company\UpdateCompanySettingsHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\DeleteInvoiceHandler;
use App\Application\Invoice\DeletePaymentHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\UpdateInternalNoteHandler;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Document\DocumentNotEditable;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');
$ctx = $s->newTenant();

// nová firma: výchozí jednotky, způsoby úhrady, řada FV, řada přijatých dokladů PF a řada výzev k úhradě VU
Assert::same(['-', 'ks', 'h', 'měs.', 'rok'], array_map(fn($u) => $u->code, $s->get(ListUnitsQuery::class)->handle($ctx)));
$methods = $s->get(ListPaymentMethodsQuery::class)->handle($ctx);
Assert::same([['transfer', 'none', true], ['cash', 'whole_currency', false]], array_map(fn($m) => [$m->code, $m->rounding, $m->showQr], $methods));
$series = $s->get(ListNumberSeriesQuery::class)->handle($ctx);
Assert::same([['FV', '{YY}11{NNNNNN}', 'year', 'issued'], ['PF', '{YY}21{NNNNNN}', 'year', 'received'], ['VU', '{YY}31{NNNNNN}', 'year', 'issued'], ['OD', '{YY}41{NNNNNN}', 'year', 'issued']],
	array_map(fn($x) => [$x->code, $x->format, $x->resetPeriod, $x->direction], $series));

// koncept bez čísla, v seznamu jako koncept; upravit a smazat jde
$draft = $s->draft($ctx);
Assert::null($draft->number);
Assert::same('10000.00', $draft->total);
$list = $s->get(ListInvoicesQuery::class)->handle($ctx, ['status' => 'draft']);
Assert::same([null], array_map(fn($i) => $i->number, $list->items));
$draft = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $draft->id, ['customer' => ['name' => 'Jiný'], 'items' => [['name' => 'A', 'quantity' => '1.5', 'unitPrice' => '99.99']]]);
Assert::same('149.99', $draft->total);
$s->get(DeleteInvoiceHandler::class)->handle($ctx, $draft->id);
Assert::exception(fn() => $s->get(GetInvoiceQuery::class)->handle($ctx, $draft->id), NotFound::class);

// vystavení: číslo, VS, snapshoty, součty, hash, PDF
$contactId = $s->contact($ctx);
$first = $s->issued($ctx, ['contactId' => $contactId, 'customer' => null]);
Assert::same('2611000001', $first->number);
Assert::same('2611000001', $first->variableSymbol);
Assert::same('issued', $first->status);
Assert::same('Jan Test', $first->supplier->party->name);
Assert::same('Fyzická osoba zapsaná v živnostenském rejstříku', $first->supplier->registryText);
Assert::same('CZ1062106701002212345678', $first->supplier->iban);
Assert::same('Odběratel s.r.o.', $first->customer->name);
Assert::same('10000.00', $first->total);
Assert::same(64, strlen((string) $first->contentHash));
Assert::notNull($first->pdfFileId);
Assert::same('2026-03-01', $first->taxableSupplyDate);
Assert::same('2611000002', $s->issued($ctx)->number);

// zpětné datování: 31. 12. 2025 vystavené v roce 2026 → řada 2025
Assert::same('2511000001', $s->issued($ctx, ['issueDate' => '2025-12-31', 'dueDate' => '2026-01-14'])->number);

// ruční číslo a navázání
Assert::same('2611000050', $s->issued($ctx, [], '2611000050')->number);
Assert::same('2611000051', $s->issued($ctx)->number);
$d = $s->draft($ctx);
Assert::exception(fn() => $s->get(IssueInvoiceHandler::class)->handle($ctx, $d->id, '2611000050'), DomainError::class, 'number_series.manual.taken');
// neúspěšné vystavení číslo nespotřebuje
Assert::same('2611000052', $s->get(IssueInvoiceHandler::class)->handle($ctx, $d->id)->number);

// vystavení bez položek / odběratele odmítnuto
$empty = $s->draft($ctx, ['items' => []]);
Assert::exception(fn() => $s->get(IssueInvoiceHandler::class)->handle($ctx, $empty->id), DomainError::class, 'invoice.issue.no_items');
Assert::exception(fn() => $s->draft($ctx, ['items' => [['name' => 'X', 'quantity' => 'abc', 'unitPrice' => '1']]]), ValidationFailed::class);

// neměnnost po odeslání: změna obsahu → DocumentNotEditable (409), poznámka jde; doklad beze změny
$s->get(MarkInvoiceSentHandler::class)->handle($ctx, $first->id);
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $first->id, ['items' => []]), DocumentNotEditable::class);
Assert::exception(fn() => $s->get(DeleteInvoiceHandler::class)->handle($ctx, $first->id), DocumentNotEditable::class);
$noted = $s->get(UpdateInternalNoteHandler::class)->handle($ctx, $first->id, 'zavolat');
Assert::same('zavolat', $noted->internalNote);
Assert::same($first->contentHash, $noted->contentHash);
Assert::true($s->get(GetInvoiceQuery::class)->verifyIntegrity($ctx, $first->id));

// změna kontaktu a firmy po vystavení doklad neovlivní
$s->get(SaveContactHandler::class)->handle($ctx, $contactId, ['name' => 'Přejmenovaný s.r.o.']);
$s->get(UpdateCompanySettingsHandler::class)->handle($ctx, ['name' => 'Nové jméno', 'registryText' => 'Jiný text']);
$again = $s->get(GetInvoiceQuery::class)->handle($ctx, $first->id);
Assert::same('Odběratel s.r.o.', $again->customer->name);
Assert::same('Jan Test', $again->supplier->party->name);
Assert::true($s->get(GetInvoiceQuery::class)->verifyIntegrity($ctx, $first->id));
// plátce DPH se nastavuje registrací k DPH, ne v údajích firmy – neznámé pole vatPayer se odmítne (422)
Assert::exception(fn() => $s->get(UpdateCompanySettingsHandler::class)->handle($ctx, ['name' => 'X', 'vatPayer' => true]), ValidationFailed::class);

// platby: 40 % → částečně, doplatek → zaplaceno, smazání vrátí stav
$pay = $s->get(RecordPaymentHandler::class);
$inv = $pay->handle($ctx, $first->id, ['amount' => '4000.00', 'paidOn' => '2026-03-05']);
Assert::same('partially_paid', $inv->paymentStatus);
Assert::same('6000.00', $inv->remainingAmount);
$inv = $pay->markAsPaid($ctx, $first->id);
Assert::same('paid', $inv->paymentStatus);
Assert::same(['4000.00', '6000.00'], array_map(fn($p) => $p->amount, $inv->payments));
$inv = $s->get(DeletePaymentHandler::class)->handle($ctx, $inv->payments[1]->id);
Assert::same('partially_paid', $inv->paymentStatus);
Assert::exception(fn() => $pay->handle($ctx, $first->id, ['amount' => '0']), ValidationFailed::class);

// storno: s platbou nejde, po smazání ano; číslo zůstává; stornovaný nelze zaplatit
$cancel = $s->get(CancelInvoiceHandler::class);
Assert::exception(fn() => $cancel->handle($ctx, $first->id, 'omyl'), DomainError::class, 'invoice.cancel.has_payments');
$s->get(DeletePaymentHandler::class)->handle($ctx, $inv->payments[0]->id);
Assert::exception(fn() => $cancel->handle($ctx, $first->id, ''), ValidationFailed::class);
$cancelled = $cancel->handle($ctx, $first->id, 'chybný odběratel');
Assert::same(['cancelled', '2611000001', 'chybný odběratel'], [$cancelled->status, $cancelled->number, $cancelled->cancelledReason]);
Assert::exception(fn() => $pay->handle($ctx, $first->id, ['amount' => '1']), DomainError::class, 'payment.document_not_issued');

// po splatnosti (odvozené)
$s->clock()->set('2026-04-30 12:00:00');
Assert::true($s->get(GetInvoiceQuery::class)->handle($ctx, $d->id)->overdue);
$overdue = $s->get(ListInvoicesQuery::class)->handle($ctx, ['overdue' => true]);
Assert::contains($d->id, array_map(fn($i) => $i->id, $overdue->items));

// audit log: kanál web a uživatel
$audit = $s->get(GetInvoiceQuery::class)->audit($ctx, $first->id);
Assert::same(['document.draft_created', 'document.issued', 'document.marked_sent', 'document.internal_note_updated', 'payment.recorded', 'payment.recorded', 'payment.deleted', 'payment.deleted', 'document.cancelled'], array_map(fn($a) => $a->action, $audit));
Assert::same('web', $audit[1]->channel);
