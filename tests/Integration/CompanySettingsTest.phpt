<?php

/**
 * Nastavení firmy, která jinak testuje jen E2E: číselné řady (založení, úprava, navázání na předchozí systém,
 * smazání nepoužité / odmítnutí použité), jednotky, způsoby platby (jediný výchozí), štítky faktury,
 * sazby DPH k datu a odhlášení ze všech zařízení.
 */

declare(strict_types=1);

use App\Application\Account\AuthenticateHandler;
use App\Application\Account\LogoutEverywhereHandler;
use App\Application\Company\DeleteUnitHandler;
use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Company\PaymentMethodDto;
use App\Application\Company\SavePaymentMethodHandler;
use App\Application\Company\SaveUnitHandler;
use App\Application\Invoice\UpdateTagsHandler;
use App\Application\NumberSeries\DeleteNumberSeriesHandler;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\NumberSeries\PreviewNextNumberQuery;
use App\Application\NumberSeries\SaveNumberSeriesHandler;
use App\Application\NumberSeries\SetLastNumberHandler;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Application\Vat\ListVatRatesQuery;
use App\Model\Account\AccountRepository;
use App\Model\Audit\AuditChannel;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');
$ctx = $s->newTenant();
$other = $s->newTenant('Jiný účet');
$readOnly = new TenantContext($ctx->accountId, null, $ctx->companyId, AuditChannel::Api, 'client', ['settings:read']);

/** @return list<string> */
$fieldErrors = static fn(ValidationFailed $e): array => array_map(fn($x) => $x->field . ':' . $x->code, $e->errors);


// --- číselné řady ---------------------------------------------------------------------------------------
$saveSeries = $s->get(SaveNumberSeriesHandler::class);
$series = $saveSeries->handle($ctx, null, ['documentType' => 'quote', 'code' => 'NAB', 'name' => 'Nabídky', 'format' => 'NAB{YYYY}-{NNN}']);
Assert::same(['quote', 'NAB', 'year', false, 'NAB2026-001'], [$series->documentType, $series->code, $series->resetPeriod, $series->hasNumbers, $series->nextNumber]);

// neplatný formát, obsazený kód, kolize vzoru s aktivní řadou, změna typu
$e = Assert::exception(fn() => $saveSeries->handle($ctx, null, ['documentType' => 'quote', 'code' => 'X', 'name' => 'X', 'format' => 'BEZ-PORADI']), ValidationFailed::class);
Assert::same('format', $e->errors[0]->field);
$e = Assert::exception(fn() => $saveSeries->handle($ctx, null, ['documentType' => 'order', 'code' => 'NAB', 'name' => 'X', 'format' => 'OBJ{YY}{NNNN}']), ValidationFailed::class);
Assert::same(['code:number_series.code_taken'], $fieldErrors($e));
$e = Assert::exception(fn() => $saveSeries->handle($ctx, null, ['documentType' => 'order', 'code' => 'OBJ', 'name' => 'X', 'format' => 'NAB{YYYY}-{NNN}']), ValidationFailed::class);
Assert::same(['format:number_series.format.collision'], $fieldErrors($e));
$e = Assert::exception(fn() => $saveSeries->handle($ctx, $series->id, ['documentType' => 'order', 'code' => 'NAB', 'name' => 'X', 'format' => 'NAB{YYYY}-{NNN}']), ValidationFailed::class);
Assert::same(['documentType:number_series.type_immutable'], $fieldErrors($e));

// úprava nepoužité řady (formát i perioda jdou změnit)
$series = $saveSeries->handle($ctx, $series->id, ['documentType' => 'quote', 'code' => 'NAB', 'name' => 'Cenové nabídky', 'format' => 'NAB{YY}{MM}{NNN}', 'resetPeriod' => 'month']);
Assert::same(['Cenové nabídky', 'month', 'NAB2603001'], [$series->name, $series->resetPeriod, $series->nextNumber]);

// navázání na předchozí systém: další číslo pokračuje, období musí odpovídat periodě, číslo se vejde do formátu
$setLast = $s->get(SetLastNumberHandler::class);
$series = $setLast->handle($ctx, $series->id, ['periodKey' => '2026-03', 'lastNumber' => 41]);
Assert::same('NAB2603042', $series->nextNumber);
Assert::same([['2026-03', 41]], array_map(fn($c) => [$c->periodKey, $c->lastNumber], $series->counters));
$e = Assert::exception(fn() => $setLast->handle($ctx, $series->id, ['periodKey' => '2026', 'lastNumber' => 1]), DomainError::class);
Assert::same('number_series.period_invalid', $e->errorCode);
$e = Assert::exception(fn() => $setLast->handle($ctx, $series->id, ['periodKey' => '2026-03', 'lastNumber' => 1000]), DomainError::class);
Assert::same('number_series.last_number.range', $e->errorCode);
Assert::exception(fn() => $setLast->handle($ctx, $series->id, ['periodKey' => 'březen', 'lastNumber' => 1]), ValidationFailed::class);
Assert::exception(fn() => $setLast->handle($readOnly, $series->id, ['periodKey' => '2026-03', 'lastNumber' => 1]), Forbidden::class);
Assert::same('NAB2603042', $s->get(ListNumberSeriesQuery::class)->get($ctx, $series->id)->nextNumber);

// cizí tenant řadu nevidí ani nesmaže
Assert::exception(fn() => $s->get(ListNumberSeriesQuery::class)->get($other, $series->id), NotFound::class);
Assert::exception(fn() => $s->get(DeleteNumberSeriesHandler::class)->handle($other, $series->id), NotFound::class);

// nepoužitou řadu jde smazat
$s->get(DeleteNumberSeriesHandler::class)->handle($ctx, $series->id);
Assert::exception(fn() => $s->get(ListNumberSeriesQuery::class)->get($ctx, $series->id), NotFound::class);

// řadu s vystaveným dokladem smazat nejde, navázat už také ne; formát se nemění
$invoice = $s->issued($ctx);
$used = $invoice->numberSeriesId;
Assert::notNull($used);
$e = Assert::exception(fn() => $s->get(DeleteNumberSeriesHandler::class)->handle($ctx, (int) $used), DomainError::class);
Assert::same('number_series.in_use', $e->errorCode);
$usedDto = $s->get(ListNumberSeriesQuery::class)->get($ctx, (int) $used);
Assert::true($usedDto->hasNumbers);
$e = Assert::exception(fn() => $setLast->handle($ctx, (int) $used, ['periodKey' => '2026', 'lastNumber' => 100]), DomainError::class);
Assert::same('number_series.last_number.already_used', $e->errorCode);
Assert::exception(fn() => $saveSeries->handle($ctx, (int) $used, [
	'documentType' => $usedDto->documentType, 'code' => $usedDto->code, 'name' => $usedDto->name, 'format' => 'J{YYYY}{NNNNN}',
]), ValidationFailed::class);
// náhled dalšího čísla navazuje na vystavenou fakturu; neplatné datum je chyba pole
$next = $s->get(PreviewNextNumberQuery::class)->handle($ctx, (int) $used, '2026-03-02');
Assert::notSame($invoice->number, $next->number);
Assert::same('2026', $next->periodKey);
Assert::exception(fn() => $s->get(PreviewNextNumberQuery::class)->handle($ctx, (int) $used, '2. 3. 2026'), ValidationFailed::class);


// --- jednotky -------------------------------------------------------------------------------------------
$saveUnit = $s->get(SaveUnitHandler::class);
$unit = $saveUnit->handle($ctx, null, ['code' => 'bal', 'label' => 'balení', 'sortOrder' => 5]);
Assert::same(['bal', 'balení', 5, true], [$unit->code, $unit->label, $unit->sortOrder, $unit->active]);
$e = Assert::exception(fn() => $saveUnit->handle($ctx, null, ['code' => 'bal', 'label' => 'duplicitní']), ValidationFailed::class);
Assert::same(['code:unit.code_taken'], $fieldErrors($e));
$unit = $saveUnit->handle($ctx, $unit->id, ['code' => 'bal', 'label' => 'balení (ks)', 'active' => false]);
Assert::same(['balení (ks)', false], [$unit->label, $unit->active]);
$units = $s->get(ListUnitsQuery::class);
Assert::contains($unit->id, array_map(fn($u) => $u->id, $units->handle($ctx)));
Assert::notContains($unit->id, array_map(fn($u) => $u->id, $units->handle($ctx, onlyActive: true)));
Assert::exception(fn() => $saveUnit->handle($other, $unit->id, ['code' => 'bal', 'label' => 'cizí']), NotFound::class);
Assert::exception(fn() => $s->get(DeleteUnitHandler::class)->handle($readOnly, $unit->id), Forbidden::class);
$s->get(DeleteUnitHandler::class)->handle($ctx, $unit->id);
Assert::notContains($unit->id, array_map(fn($u) => $u->id, $units->handle($ctx)));


// --- způsoby platby: výchozí je jen jeden ----------------------------------------------------------------
$saveMethod = $s->get(SavePaymentMethodHandler::class);
$card = $saveMethod->handle($ctx, null, ['code' => 'card', 'label' => 'Kartou online', 'isDefault' => true]);
$methods = $s->get(ListPaymentMethodsQuery::class)->handle($ctx);
Assert::same([$card->id], array_values(array_map(fn($m) => $m->id, array_filter($methods, fn($m) => $m->isDefault))));
$transfer = current(array_filter($methods, fn($m) => $m->code === 'transfer'));
Assert::type(PaymentMethodDto::class, $transfer);
$saveMethod->handle($ctx, $transfer->id, ['code' => 'transfer', 'label' => $transfer->label, 'showBankDetails' => true, 'showQr' => true, 'isDefault' => true]);
$defaults = array_filter($s->get(ListPaymentMethodsQuery::class)->handle($ctx), fn($m) => $m->isDefault);
Assert::same([$transfer->id], array_values(array_map(fn($m) => $m->id, $defaults)));
$card = $saveMethod->handle($ctx, $card->id, ['code' => 'card', 'label' => 'Kartou', 'rounding' => 'whole_currency', 'active' => false]);
Assert::same(['Kartou', 'whole_currency', false, false], [$card->label, $card->rounding, $card->active, $card->isDefault]);
Assert::exception(fn() => $saveMethod->handle($ctx, null, ['code' => 'bitcoin', 'label' => 'X']), ValidationFailed::class);


// --- štítky faktury (jdou měnit i na vystavené, ořez, bez duplicit) ---------------------------------------
$tagged = $s->get(UpdateTagsHandler::class)->handle($ctx, $invoice->id, [' klient A ', 'klient A', '', 'Q1', str_repeat('x', 60)]);
Assert::same(['klient A', 'Q1', str_repeat('x', 50)], $tagged->tags);
Assert::same([], $s->get(UpdateTagsHandler::class)->handle($ctx, $invoice->id, [])->tags);
Assert::exception(fn() => $s->get(UpdateTagsHandler::class)->handle($other, $invoice->id, ['x']), NotFound::class);


// --- sazby DPH k datu ------------------------------------------------------------------------------------
$rates = $s->get(ListVatRatesQuery::class);
$current = array_map(fn($r) => $r->rate, $rates->handle($ctx, ['date' => '2026-03-01']));
Assert::contains('21', array_map(fn($r) => rtrim(rtrim($r, '0'), '.'), $current));
Assert::true(count($rates->handle($ctx, ['all' => true])) >= count($current));
$options = $rates->options(new DateTimeImmutable('2026-03-01'), 'bez DPH', 'do %date%');
Assert::same('bez DPH', $options['none']);
Assert::same('none', array_key_last($options));
Assert::exception(fn() => $rates->handle(new TenantContext($ctx->accountId, null, $ctx->companyId, AuditChannel::Api, 'c', ['settings:read'])), Forbidden::class);


// --- odhlášení ze všech zařízení zvýší verzi session ----------------------------------------------------
$user = $s->get(AccountRepository::class)->getUser((int) $ctx->userId);
$before = $user->getSessionVersion();
$s->get(LogoutEverywhereHandler::class)->handle($ctx);
Assert::same($before + 1, $s->get(AccountRepository::class)->getUser((int) $ctx->userId)->getSessionVersion());
$email = $user->getEmail();
Assert::same($before + 1, $s->get(AuthenticateHandler::class)->handle($email, 'heslo-heslo-123', '127.0.0.1')->sessionVersion);
