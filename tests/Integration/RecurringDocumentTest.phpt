<?php

/**
 * Pravidelné doklady: šablona (validace, symboly, náhled), plánovač
 * vystaví výzvu k úhradě za období s textem položky z období a aktuálním odběratelem, idempotence (dvojí běh téhož
 * dne), dohánění zmeškaných období s limitem, konec datem i počtem, přeskočení, pozastavení, chyba jedné šablony
 * neblokuje ostatní, režim koncept / faktura (DUZP plátce = konec období), uhrazená výzva z šablony → faktura,
 * smazání šablony nechá doklady; REST.
 */

declare(strict_types=1);

use App\Application\Contact\DeactivateContactHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Recurring\IssueRecurringDocumentHandler;
use App\Application\Recurring\ListRecurringDocumentsQuery;
use App\Application\Recurring\RecurringScheduleHandler;
use App\Application\Recurring\RunRecurringDocumentsHandler;
use App\Application\Recurring\SaveRecurringDocumentHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-25 06:00:00');
$ctx = $s->newTenant('Jana Předplatná');
$s->bankAccount($ctx);
$save = $s->get(SaveRecurringDocumentHandler::class);
$list = $s->get(ListRecurringDocumentsQuery::class);
$run = $s->get(RunRecurringDocumentsHandler::class);
$schedule = $s->get(RecurringScheduleHandler::class);
$contacts = $s->get(SaveContactHandler::class);
$contactId = $contacts->handle($ctx, null, ['name' => 'Předplatitel s.r.o.', 'ico' => '87654321', 'street' => 'Stará 1', 'city' => 'Brno'])->id;
$template = static fn(array $override = []) => $override + [
	'name' => 'Předplatné ACME', 'contactId' => $contactId, 'outputType' => 'proforma', 'startsOn' => '2026-04-01',
	'issueOffsetDays' => 5, 'dueDays' => 10,
	'items' => [['name' => 'Předplatné {mesic} {rok}', 'unitPrice' => '3000'], ['name' => 'Podpora ({obdobi})', 'unitPrice' => '500']],
];

// validace: neznámý symbol, konec před začátkem, řada jiného typu
$fieldErrors = static function (callable $fn): array {
	$e = Assert::exception($fn, ValidationFailed::class);
	return array_map(static fn($f) => [$f->field, $f->code], $e->errors);
};
Assert::same([['items.0.name', 'unknown_placeholder']], $fieldErrors(static fn() => $save->handle($ctx, null, $template(['items' => [['name' => 'Předplatné {mesice}', 'unitPrice' => '1']]]))));
Assert::same([['endsOn', 'recurring_ends_before_start']], $fieldErrors(static fn() => $save->handle($ctx, null, $template(['endsOn' => '2026-03-01']))));

// šablona: příští období a den vystavení (5 dní předem), náhled s textem položky
$monthly = $save->handle($ctx, null, $template());
Assert::same(['2026-04-01', '2026-04-30', '2026-03-27', false, '3500.00'], [$monthly->nextPeriodFrom, $monthly->nextPeriodTo, $monthly->nextIssueOn, $monthly->finished, $monthly->total]);
$preview = $list->preview($ctx, $monthly->id, ['count' => 3]);
Assert::same([['2026-04-01', '2026-03-27', 'Předplatné duben 2026'], ['2026-05-01', '2026-04-26', 'Předplatné květen 2026'], ['2026-06-01', '2026-05-27', 'Předplatné červen 2026']],
	array_map(static fn($p) => [$p->periodFrom, $p->issueOn, $p->firstItem], $preview));

// den vystavení ještě nenastal
Assert::same(['issued' => 0, 'failed' => 0, 'templates' => 0], $run->handle(companyId: $ctx->companyId()));

// 27. 3.: vystaví výzvu za duben; odběratel aktuální z kontaktu
$contacts->handle($ctx, $contactId, ['name' => 'Předplatitel s.r.o.', 'ico' => '87654321', 'street' => 'Nová 5', 'city' => 'Praha']);
$s->clock()->set('2026-03-27 06:00:00');
Assert::same(['issued' => 1, 'failed' => 0, 'templates' => 1], $run->handle(companyId: $ctx->companyId()));
Assert::same(['issued' => 0, 'failed' => 0, 'templates' => 0], $run->handle(companyId: $ctx->companyId())); // dvojí běh téhož dne
$docs = $list->documents($ctx, $monthly->id);
Assert::count(1, $docs);
$april = $s->get(GetInvoiceQuery::class)->handle($ctx, $docs[0]->id, IssuedDocumentKind::PaymentRequest);
Assert::same(['proforma', 'issued', '2631000001', '2026-03-27', '2026-04-06', '2026-04-01', '2026-04-30'],
	[$april->type, $april->status, $april->number, $april->issueDate, $april->dueDate, $april->periodFrom, $april->periodTo]);
Assert::same(['Předplatné duben 2026', 'Podpora (1. 4. 2026 – 30. 4. 2026)'], array_map(static fn($i) => $i->name, $april->items));
Assert::same(['Nová 5', 'Praha'], [$april->customer->street, $april->customer->city]);
Assert::same(['2026-05-01', '2026-04-26', 1], [($t = $list->get($ctx, $monthly->id))->nextPeriodFrom, $t->nextIssueOn, $t->occurrences]);

// uhrazená výzva z šablony → faktura s obdobím
$paid = $s->get(RecordPaymentHandler::class)->handle($ctx, $april->id, ['amount' => '3500.00', 'paidOn' => '2026-03-28'], IssuedDocumentKind::PaymentRequest);
$aprilInvoice = $s->get(GetInvoiceQuery::class)->handle($ctx, (int) $paid->relatedDocumentId);
Assert::same(['2026-04-01', '2026-04-30', 'Předplatné duben 2026'], [$aprilInvoice->periodFrom, $aprilInvoice->periodTo, $aprilInvoice->items[0]->name]);

// výpadek plánovače: 15. 7. doběhnou zmeškaná období květen–srpen (vystavení srpna 27. 7. ještě ne)
$s->clock()->set('2026-07-15 06:00:00');
Assert::same(['issued' => 3, 'failed' => 0, 'templates' => 1], $run->handle(companyId: $ctx->companyId()));
Assert::same(['2631000004', 'Předplatné červenec 2026'], [($last = $list->documents($ctx, $monthly->id)[0])->number, $s->get(GetInvoiceQuery::class)->handle($ctx, $last->id, IssuedDocumentKind::PaymentRequest)->items[0]->name]);
// limit dohánění: šablona od roku 2024 vystaví za běh nejvýše CatchUpLimit dokladů
$old = $save->handle($ctx, null, $template(['name' => 'Stará', 'startsOn' => '2024-01-01', 'issueOffsetDays' => 0]));
Assert::same(RunRecurringDocumentsHandler::CatchUpLimit, $run->handle(companyId: $ctx->companyId())['issued']);
Assert::same('2025-01-01', $list->get($ctx, $old->id)->nextPeriodFrom);
$save->delete($ctx, $old->id);

// přeskočení, pozastavení, obnovení
Assert::same('2026-09-01', $schedule->skip($ctx, $monthly->id)->nextPeriodFrom);
$schedule->pause($ctx, $monthly->id);
$s->clock()->set('2026-09-01 06:00:00');
Assert::same(0, $run->handle(companyId: $ctx->companyId())['issued']);
Assert::true($schedule->resume($ctx, $monthly->id)->active);
Assert::same(1, $run->handle(companyId: $ctx->companyId())['issued']);
// začátek a interval po vystavení nejdou změnit, ostatní ano
Assert::exception(static fn() => $save->handle($ctx, $monthly->id, $template(['startsOn' => '2026-05-01'])), DomainError::class, 'recurring.schedule_locked');
Assert::same('Předplatné ACME (upraveno)', $save->handle($ctx, $monthly->id, $template(['name' => 'Předplatné ACME (upraveno)']))->name);

// konec počtem a datem
$twice = $save->handle($ctx, null, $template(['name' => 'Dvakrát', 'startsOn' => '2026-09-01', 'issueOffsetDays' => 0, 'maxOccurrences' => 2]));
$s->get(IssueRecurringDocumentHandler::class)->handle($ctx, $twice->id); // „Vystavit nyní“
$s->get(IssueRecurringDocumentHandler::class)->handle($ctx, $twice->id);
Assert::same([true, null, 2], [($t = $list->get($ctx, $twice->id))->finished, $t->nextIssueOn, $t->occurrences]);
Assert::exception(static fn() => $s->get(IssueRecurringDocumentHandler::class)->handle($ctx, $twice->id), DomainError::class, 'recurring.finished');
$until = $save->handle($ctx, null, $template(['name' => 'Do konce září', 'startsOn' => '2026-08-01', 'endsOn' => '2026-09-30', 'issueOffsetDays' => 0]));
Assert::same(2, $run->handle(companyId: $ctx->companyId())['issued']);
Assert::true($list->get($ctx, $until->id)->finished);

// faktura rovnou, režim koncept; plátce DPH: DUZP = konec období
$s->vatPayerSince($ctx, '2026-07-01');
$invoiceTemplate = $save->handle($ctx, null, $template(['name' => 'Faktura čtvrtletně', 'outputType' => 'invoice', 'startsOn' => '2026-07-01', 'intervalCount' => 3, 'billInArrears' => true, 'issueOffsetDays' => 0]));
Assert::same('2026-09-30', $invoiceTemplate->nextIssueOn);
$s->clock()->set('2026-10-01 06:00:00');
$run->handle(companyId: $ctx->companyId());
$quarter = $s->get(GetInvoiceQuery::class)->handle($ctx, $list->documents($ctx, $invoiceTemplate->id)[0]->id);
Assert::same(['invoice', '2026-10-01', '2026-09-30', 'Předplatné červenec 2026'], [$quarter->type, $quarter->issueDate, $quarter->taxableSupplyDate, $quarter->items[0]->name]);
// plátce k DUZP: šablona bez sazeb → základní sazba
Assert::same(['with_vat', '21.00'], [$quarter->vatMode, $quarter->items[0]->vatRate]);
$draftTemplate = $save->handle($ctx, null, $template(['name' => 'Koncept', 'startsOn' => '2026-10-01', 'issueOffsetDays' => 0, 'issueMode' => 'draft']));
$run->handle(companyId: $ctx->companyId());
Assert::same(['draft', null], [($d = $list->documents($ctx, $draftTemplate->id)[0])->status, $d->number]);
// sazby a režim šablony: 12 %, mimo DPH; režim exempt bez důvodu by vystavení zastavil – šablona si ho pamatuje
$rated = $save->handle($ctx, null, $template(['name' => 'Se sazbami', 'outputType' => 'invoice', 'startsOn' => '2026-10-01', 'issueOffsetDays' => 0, 'issueMode' => 'draft',
	'items' => [['name' => 'Kniha', 'unitPrice' => '100', 'vatRate' => '12'], ['name' => 'Poštovné', 'unitPrice' => '50', 'vatRate' => 'none']]]));
Assert::same(['12', 'none'], array_map(static fn($i) => $i->vatRate, $rated->items));
$run->handle(companyId: $ctx->companyId());
$ratedDoc = $s->get(GetInvoiceQuery::class)->handle($ctx, $list->documents($ctx, $rated->id)[0]->id);
Assert::same(['with_vat', '12.00', null, '162.00'], [$ratedDoc->vatMode, $ratedDoc->items[0]->vatRate, $ratedDoc->items[1]->vatRate, $ratedDoc->total]);
Assert::same('outside_scope', $save->handle($ctx, $rated->id, $template(['name' => 'Se sazbami', 'outputType' => 'invoice', 'startsOn' => '2026-10-01', 'vatMode' => 'outside_scope']))->vatMode);

// chyba jedné šablony (neaktivní odběratel) neblokuje ostatní, zapíše se a šablona se neposune
$otherContact = $contacts->handle($ctx, null, ['name' => 'Odchozí s.r.o.', 'city' => 'Brno'])->id;
$broken = $save->handle($ctx, null, $template(['name' => 'Rozbitá', 'contactId' => $otherContact, 'startsOn' => '2026-11-01', 'issueOffsetDays' => 0]));
$healthy = $save->handle($ctx, null, $template(['name' => 'Zdravá', 'startsOn' => '2026-11-01', 'issueOffsetDays' => 0]));
$s->get(DeactivateContactHandler::class)->handle($ctx, $otherContact);
$s->clock()->set('2026-11-01 06:00:00');
$result = $run->handle(companyId: $ctx->companyId());
Assert::true($result['failed'] >= 1);
Assert::same(['recurring.contact_inactive', '2026-11-01', 0], [($b = $list->get($ctx, $broken->id))->lastError, $b->nextPeriodFrom, $b->occurrences]);
// text chyby s parametry (jméno odběratele), jak ho ukazuje detail šablony
Assert::same(['name' => 'Odchozí s.r.o.'], $b->lastErrorParams);
Assert::same('Odběratel Odchozí s.r.o. je neaktivní – aktivujte kontakt nebo šablonu upravte.',
	$s->get(Nette\Localization\Translator::class)->translate('errors.' . $b->lastError, $b->lastErrorParams));
Assert::same([null, []], [($r = $schedule->resume($ctx, $broken->id))->lastError, $r->lastErrorParams]);
Assert::same(1, $list->get($ctx, $healthy->id)->occurrences);

// smazání šablony: doklady zůstanou
$aprilId = $april->id;
$save->delete($ctx, $monthly->id);
Assert::same('2631000001', $s->get(GetInvoiceQuery::class)->handle($ctx, $aprilId, IssuedDocumentKind::PaymentRequest)->number);

// REST: založení, náhled, vystavit nyní
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$base = "/companies/{$ctx->companyId()}/recurring-documents";
$created = $http->rest('POST', $base, $token, $template(['name' => 'API předplatné', 'startsOn' => '2027-01-01']));
Assert::same(201, $created['status'], $created['body']);
$id = $created['json']['id'];
Assert::same('Předplatné leden 2027', $http->rest('GET', "$base/$id/preview", $token)['json'][0]['firstItem']);
$issued = $http->rest('POST', "$base/$id/issue", $token, [], ['Idempotency-Key' => 'rd-1']);
Assert::same(201, $issued['status'], $issued['body']);
Assert::same(['proforma', '2027-01-01'], [$issued['json']['type'], $issued['json']['periodFrom']]);
Assert::same(1, count($http->rest('GET', "$base/$id/documents", $token)['json']));
