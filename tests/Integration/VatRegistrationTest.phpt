<?php

/**
 * Registrace k DPH: intervaly přes služby, stav k datu, budoucí
 * registrace, snapshot dodavatele podle stavu k DUZP (DIČ registrace), kolize s vystavenými doklady odmítnuta,
 * smazání jen bez dokladů, IO → plátce, ověření DIČ v Registru plátců DPH (jen informace), výzva uhrazená
 * před registrací → faktura neplátce, audit, REST + MCP, izolace tenantů, update_company_settings bez vatPayer.
 */

declare(strict_types=1);

use App\Application\Company\UpdateCompanySettingsHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Registry\LookupVatPayerQuery;
use App\Application\Shared\AuditLog;
use App\Application\Shared\ValidationFailed;
use App\Application\Vat\DeleteVatRegistrationHandler;
use App\Application\Vat\EndVatRegistrationHandler;
use App\Application\Vat\GetVatStatusQuery;
use App\Application\Vat\ListVatRegistrationsQuery;
use App\Application\Vat\SaveVatRegistrationHandler;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\FixtureVatPayerRegistry;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant('Jana Plátcová');
$save = $s->get(SaveVatRegistrationHandler::class);
$end = $s->get(EndVatRegistrationHandler::class);
$delete = $s->get(DeleteVatRegistrationHandler::class);
$list = $s->get(ListVatRegistrationsQuery::class);
$status = $s->get(GetVatStatusQuery::class);
$get = $s->get(GetInvoiceQuery::class);
$code = static fn(Closure $fn): array => array_map(
	static fn($e) => [$e->field, $e->code],
	Assert::exception($fn, ValidationFailed::class)->errors,
);
$payer = static fn(string $from, ?string $to = null, string $dic = 'CZ8001011234') => ['status' => 'payer', 'validFrom' => $from, 'validTo' => $to, 'dic' => $dic, 'taxPeriod' => 'month'];

// neplátce: faktura z 20. 2. (čas testů 1. 3. 2026)
$february = $s->issued($ctx, ['issueDate' => '2026-02-20']);
Assert::false($february->supplier->vatPayer);
Assert::same('none', $status->handle($ctx)->status);

// registrace plátce od zítřka (rozhodnutí FÚ) – dnes ještě neplátce, budoucí změna v přehledu
$result = $save->handle($ctx, null, $payer('2026-03-02') + ['note' => 'č. j. 123/26']);
Assert::null($result->registryCheck); // registrace ještě neplatí → neověřuje se
Assert::same(['none', '2026-03-02', 'payer'], [$result->current->status, $result->current->nextChange, $result->current->nextStatus]);
Assert::same([['payer', '2026-03-02', null, 'CZ8001011234', 'month', 'č. j. 123/26']], array_map(
	static fn($r) => [$r->status, $r->validFrom, $r->validTo, $r->dic, $r->taxPeriod, $r->note], $result->registrations,
));
$registrationId = $result->registrations[0]->id;
Assert::same(['payer', 'CZ8001011234', 'month', '2026-03-02'], [($st = $status->handle($ctx, ['date' => '2026-03-02']))->status, $st->dic, $st->taxPeriod, $st->validFrom]);
$today = $s->issued($ctx);
Assert::false($today->supplier->vatPayer); // DUZP 1. 3. = ještě neplátce

// od 2. 3. plátce: snapshot dodavatele s DIČ registrace
$s->clock()->set('2026-03-05 09:00:00');
$march = $s->issued($ctx);
Assert::same([true, 'CZ8001011234', '2026-03-05'], [$march->supplier->vatPayer, $march->supplier->party->dic, $march->taxableSupplyDate]);
Assert::true($get->verifyIntegrity($ctx, $march->id));

// kolize s vystavenými doklady: posun začátku za fakturu plátce / před faktury neplátce, konec před ní → odmítnuto
$conflict = Assert::exception(fn() => $save->handle($ctx, $registrationId, $payer('2026-03-10')), ValidationFailed::class)->errors[0];
Assert::same(['validFrom', 'vat_registration.conflicts_documents', 1], [$conflict->field, $conflict->code, $conflict->params['count']]);
Assert::contains((string) $march->number, (string) $conflict->params['documents']);
Assert::same(2, Assert::exception(fn() => $save->handle($ctx, $registrationId, $payer('2026-02-01')), ValidationFailed::class)->errors[0]->params['count']);
Assert::same([['validTo', 'vat_registration.conflicts_documents']], $code(fn() => $end->handle($ctx, $registrationId, ['validTo' => '2026-03-04'])));
Assert::same('2026-03-02', $list->handle($ctx)->registrations[0]->validFrom); // nic se neuložilo
// smazat nejde (v období je faktura), ukončit po poslední faktuře ano
Assert::same([['id', 'vat_registration.has_documents']], $code(fn() => $delete->handle($ctx, $registrationId)));
$ended = $end->handle($ctx, $registrationId, ['validTo' => '2026-03-31']);
Assert::same(['payer', '2026-03-31', '2026-04-01', 'none'], [$ended->current->status, $ended->current->validTo, $ended->current->nextChange, $ended->current->nextStatus]);

// validace a překryv jako chyby polí
Assert::same([['validFrom', 'vat_registration.overlap']], $code(fn() => $save->handle($ctx, null, $payer('2026-03-31', '2026-04-30'))));
Assert::same([['validTo', 'vat_registration.valid_to_before_from']], $code(fn() => $save->handle($ctx, null, $payer('2026-05-01', '2026-04-30'))));
Assert::same([['taxPeriod', 'vat_registration.tax_period_required']], $code(fn() => $save->handle($ctx, null, ['taxPeriod' => null] + $payer('2026-05-01'))));
Assert::same('dic', $code(fn() => $save->handle($ctx, null, $payer('2026-05-01', dic: 'SK1234567890')))[0][0]);
Assert::exception(fn() => $save->handle($ctx, 999999, $payer('2026-05-01')), NotFound::class);

// identifikovaná osoba od 1. 4., ověření DIČ v registru (fixtura CZ8001011234 = identifikovaná osoba)
$s->clock()->set('2026-04-02 09:00:00');
$identified = $save->handle($ctx, null, ['status' => 'identified', 'validFrom' => '2026-04-01', 'dic' => 'CZ8001011234']);
Assert::same(['confirmed', 'identified', null], [$identified->registryCheck, $identified->current->status, $identified->current->taxPeriod]);
$april = $s->issued($ctx);
Assert::false($april->supplier->vatPayer);
$ioId = $identified->registrations[1]->id;
// IO → plátce od 1. 5.: trvající IO se ukončí 30. 4.; registr vede DIČ jako IO → different_type až u platné registrace
$s->clock()->set('2026-05-02 09:00:00');
$toPayer = $save->handle($ctx, null, $payer('2026-05-01'));
Assert::same('different_type', $toPayer->registryCheck);
Assert::same(['2026-04-30', 'payer'], [$toPayer->registrations[1]->validTo, $toPayer->current->status]);
Assert::same('not_found', $save->handle($ctx, $toPayer->registrations[2]->id, $payer('2026-05-01', dic: 'CZ12345678'))->registryCheck);
Assert::same('unavailable', $save->handle($ctx, $toPayer->registrations[2]->id, $payer('2026-05-01', dic: FixtureVatPayerRegistry::UnavailableDic))->registryCheck);
// DIČ firmy se synchronizuje s registrací platnou dnes
Assert::same(FixtureVatPayerRegistry::UnavailableDic, $s->get(App\Application\Company\GetCompanySettingsQuery::class)->handle($ctx)->dic);
// interval bez dokladů jde smazat
$delete->handle($ctx, $toPayer->registrations[2]->id);
Assert::same('none', $status->handle($ctx)->status);
Assert::same(['identified'], array_map(static fn($r) => $r->status, array_slice($list->handle($ctx)->registrations, 1)));
$end->handle($ctx, $ioId, ['validTo' => null]); // IO znovu trvá
Assert::same('identified', $status->handle($ctx)->status);
$actions = array_map(static fn($e) => $e->action, $s->get(AuditLog::class)->history($ctx->accountId, 'company', $ctx->companyId()));
foreach (['vat_registration.created', 'vat_registration.updated', 'vat_registration.ended', 'vat_registration.deleted'] as $action) {
	Assert::contains($action, $actions);
}

// výzva uhrazená před začátkem plátcovství, faktura vystavená už v plátcovství: DUZP = den úhrady → doklad neplátce
$p = $s->newTenant('Petr Přechodný');
$s->clock()->set('2026-05-29 09:00:00');
$proforma = $s->issuedPaymentRequest($p, ['issueDate' => '2026-05-29', 'items' => [['name' => 'Záloha', 'unitPrice' => '5000']]]);
$s->get(SaveVatRegistrationHandler::class)->handle($p, null, $payer('2026-06-01', dic: 'CZ12345679'));
$s->clock()->set('2026-06-03 09:00:00');
$settled = $s->get(RecordPaymentHandler::class)->handle($p, $proforma->id, ['amount' => '5000.00', 'paidOn' => '2026-05-30'], IssuedDocumentKind::PaymentRequest);
$fromProforma = $get->handle($p, (int) $settled->relatedDocumentId);
Assert::same(['2026-06-03', '2026-05-30', false], [$fromProforma->issueDate, $fromProforma->taxableSupplyDate, $fromProforma->supplier->vatPayer]);
// úhrada už v plátcovství → daňový doklad s DUZP = den úhrady
$proforma2 = $s->issuedPaymentRequest($p, ['items' => [['name' => 'Záloha 2', 'unitPrice' => '1000']]]);
$settled2 = $s->get(RecordPaymentHandler::class)->handle($p, $proforma2->id, ['amount' => '1210.00', 'paidOn' => '2026-06-02'], IssuedDocumentKind::PaymentRequest);
$payerInvoice = $get->handle($p, (int) $settled2->relatedDocumentId);
Assert::same(['2026-06-02', true, 'CZ12345679'], [$payerInvoice->taxableSupplyDate, $payerInvoice->supplier->vatPayer, $payerInvoice->supplier->party->dic]);

// izolace tenantů: registrace jiné firmy = 404
Assert::exception(fn() => $end->handle($p, $ioId, ['validTo' => '2026-12-31']), NotFound::class);
Assert::exception(fn() => $delete->handle($p, $ioId), NotFound::class);

// update_company_settings už pole vatPayer nezná
Assert::exception(fn() => $s->get(UpdateCompanySettingsHandler::class)->handle($ctx, ['name' => 'X', 'vatPayer' => true]), ValidationFailed::class);

// Registr plátců DPH přes službu
$lookup = $s->get(LookupVatPayerQuery::class);
Assert::same(['payer', false, ['2000145399/0800', 'SK3112000000198742637541']], [($v = $lookup->handle($ctx, ['dic' => 'CZ12345679']))->type, $v->unreliable, $v->bankAccounts]);
Assert::true($lookup->handle($ctx, ['dic' => 'CZ99999990'])->unreliable);
Assert::same('not_found', $lookup->handle($ctx, ['dic' => 'CZ12345678'])->type);
Assert::exception(fn() => $lookup->handle($ctx, ['dic' => FixtureVatPayerRegistry::UnavailableDic]), DomainError::class, 'vat_registry.unavailable');
Assert::exception(fn() => $lookup->handle($ctx, ['dic' => '12345678']), ValidationFailed::class);

// REST + MCP
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$r = $s->newTenant('Rest Plátce');
$token = $oauth->clientCredentialsToken($r);
$c = $r->companyId();
$created = $http->rest('POST', "/companies/$c/vat-registrations", $token, $payer('2026-01-01', dic: 'CZ12345679'));
Assert::same(201, $created['status'], $created['body']);
Assert::same(['payer', 'confirmed'], [$created['json']['current']['status'], $created['json']['registryCheck']]);
$id = $created['json']['registrations'][0]['id'];
Assert::same('payer', $http->rest('GET', "/companies/$c/vat-status?date=2026-01-01", $token)['json']['status']);
Assert::same('none', $http->rest('GET', "/companies/$c/vat-status?date=2025-12-31", $token)['json']['status']);
Assert::same(422, $http->rest('POST', "/companies/$c/vat-registrations", $token, $payer('2026-02-01', '2026-01-01'))['status']);
Assert::same(200, $http->rest('POST', "/companies/$c/vat-registrations/$id/end", $token, ['validTo' => '2026-12-31'])['status']);
Assert::same('2026-12-31', $http->rest('GET', "/companies/$c/vat-registrations", $token)['json']['registrations'][0]['validTo']);
Assert::same(422, $http->rest('PUT', "/companies/$c/settings", $token, ['name' => 'Rest Plátce', 'vatPayer' => true])['status']);
Assert::same(204, $http->rest('DELETE', "/companies/$c/vat-registrations/$id", $token)['status']);
Assert::same([], $http->rest('GET', "/companies/$c/vat-registrations", $token)['json']['registrations']);
$vatPayer = $http->rest('GET', '/registry/vat-payers?dic=CZ99999990', $token);
Assert::same([200, true, '2025-06-10'], [$vatPayer['status'], $vatPayer['json']['unreliable'], $vatPayer['json']['unreliableSince']]);
$readOnly = $oauth->clientCredentialsToken($r, ['settings:read']);
Assert::same(403, $http->rest('POST', "/companies/$c/vat-registrations", $readOnly, $payer('2026-01-01'))['status']);

$init = $http->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
	'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1'],
]], $token);
$session = $init['headers']['mcp-session-id'] ?? null;
$http->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $session);
$tools = array_column($http->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $token, $session)['json']['result']['tools'], null, 'name');
foreach (['list_vat_registrations', 'get_vat_status', 'create_vat_registration', 'update_vat_registration', 'end_vat_registration', 'delete_vat_registration', 'lookup_vat_payer'] as $tool) {
	Assert::true(isset($tools[$tool]), $tool);
}
Assert::true($tools['delete_vat_registration']['annotations']['destructiveHint'] ?? false);
$mcp = $http->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => [
	'name' => 'create_vat_registration', 'arguments' => ['companyId' => $c, 'status' => 'identified', 'validFrom' => '2026-02-01', 'dic' => 'CZ8001011234'],
]], $token, $session)['json']['result'];
Assert::false($mcp['isError'] ?? false, json_encode($mcp));
Assert::same('identified', $mcp['structuredContent']['current']['status']);
