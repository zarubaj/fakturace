<?php

/**
 * Daňový přehled nad DB: příjmy z plateb (peněžní princip) vs. obrat z faktur podle data plnění, stornované doklady,
 * profil a poměrný probíhající rok, snapshot uzavřeného roku a přepočet, chybějící parametry, validace,
 * izolace tenantů, kontrakt REST/MCP a scopes tax:*; právnická osoba jen výnosy a limity, bez profilu a výpočtu.
 */

declare(strict_types=1);

use App\Application\Company\UpdateCompanySettingsHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Shared\Forbidden;
use App\Application\Shared\ValidationFailed;
use App\Application\Tax\GetLegislationParametersQuery;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Application\Tax\ListTaxYearsQuery;
use App\Application\Tax\RecalculateClosedYearHandler;
use App\Application\Tax\SaveTaxYearProfileHandler;
use App\Application\Tax\TaxOverviewDto;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$overview = static fn($ctx, int $year, array $in = []): TaxOverviewDto => $s->get(GetTaxOverviewQuery::class)->handle($ctx, $year, $in);
$save = static fn($ctx, int $year, array $in): TaxOverviewDto => $s->get(SaveTaxYearProfileHandler::class)->handle($ctx, $year, $in);
$pay = static fn($ctx, int $id, string $amount, string $paidOn) => $s->get(RecordPaymentHandler::class)->handle($ctx, $id, ['amount' => $amount, 'paidOn' => $paidOn]);
$limit = static fn(TaxOverviewDto $o, string $code) => array_values(array_filter($o->limits, static fn($l) => $l->code === $code))[0] ?? null;

$ctx = $s->newTenant('Daňová OSVČ');
// prosinec 2025: faktura A 10 000 (zaplaceno 4 000 v prosinci), faktura B 10 000 zaplacená až v lednu 2026
$s->clock()->set('2025-12-15 10:00:00');
$a = $s->issued($ctx, ['issueDate' => '2025-12-15']);
$pay($ctx, $a->id, '4000.00', '2025-12-20');
$s->clock()->set('2025-12-20 10:00:00');
$b = $s->issued($ctx, ['issueDate' => '2025-12-20']);
$s->clock()->set('2026-01-10 10:00:00');
$pay($ctx, $b->id, '10000.00', '2026-01-10');
// únor 2026: faktura C stornovaná (do obratu ani příjmů nepatří), faktura D 2 500 zaplacená v únoru
$s->clock()->set('2026-02-01 10:00:00');
$c = $s->issued($ctx, ['issueDate' => '2026-02-01']);
$s->get(CancelInvoiceHandler::class)->handle($ctx, $c->id, 'chyba');
$d = $s->issued($ctx, ['issueDate' => '2026-02-01', 'items' => [['name' => 'Konzultace', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '2500.00']]]);
$pay($ctx, $d->id, '2500.00', '2026-02-05');
$s->clock()->set('2026-03-01 12:00:00');

// probíhající rok bez profilu: příjmy po měsících a limity, bez výsledku
$o = $overview($ctx, 2026);
Assert::false($o->closed);
Assert::same(3, $o->months);
Assert::same('2026-03-01', $o->asOf);
Assert::same('12500.00', $o->income);
Assert::same(['10000.00', '2500.00', '0.00', '0.00'], array_map(static fn($m) => $m->amount, array_slice($o->incomeByMonth, 0, 4)));
Assert::same([true, true, true, false], array_map(static fn($m) => $m->counted, array_slice($o->incomeByMonth, 0, 4)));
Assert::same('2500.00', $o->turnover); // C stornovaná, B patří do obratu 2025
Assert::null($o->profile);
Assert::null($o->result);
Assert::null($o->missingParameter, json_encode($o->missingParameter?->toArray()));
Assert::same('1997500.00', $limit($o, 'vat_turnover')?->remaining);
Assert::same('ok', $limit($o, 'vat_turnover')?->status);
Assert::notNull($limit($o, 'tax_high_threshold'));
Assert::null($limit($o, 'child_bonus_income'));

// uzavřený rok 2025: platba v lednu 2026 za fakturu z prosince patří do 2026, obrat do 2025
$o25 = $overview($ctx, 2025);
Assert::true($o25->closed);
Assert::same(12, $o25->months);
Assert::same('2025-12-31', $o25->asOf);
Assert::same('4000.00', $o25->income);
Assert::same('20000.00', $o25->turnover);
Assert::null($o25->snapshot);

// profil probíhajícího roku → výsledek s poměrným rozpočtem k 1. 3. (m = 3)
$o = $save($ctx, 2026, ['childrenCount' => 1, 'retirementDps' => '30000']);
Assert::same(1, $o->profile?->childrenCount);
Assert::same(array_fill(0, 12, 'main'), $o->profile?->activityMonths);
$r = $o->result;
Assert::notNull($r);
Assert::same('12500.00', $r->income);
Assert::same('5000.00', $r->profit);
// DPS 30 000 × 3/12 − práh 5 100 = 2 400 → základ 2 600, daň 390; sleva 30 840 × 3/12 = 7 710 jen do výše daně
Assert::same('2400.00', $r->deductions);
Assert::same('390.00', $r->taxpayerCredit);
$creditLine = array_values(array_filter($r->breakdown, static fn($l) => $l->code === 'credit_taxpayer'))[0];
Assert::same('7710.00', $creditLine->operands['credit']['value']);
Assert::contains('credit.taxpayer', $r->prorated);
Assert::contains('social.minimum', $r->prorated);
Assert::same('51417.00', $r->socialMinimum); // 3 × 17 139
Assert::same('15014.00', $r->social); // 51 417 × 29,2 % = 15 013,76 → nahoru
Assert::same('child_bonus_income', $limit($o, 'child_bonus_income')?->code);
Assert::same('below', $limit($o, 'child_bonus_income')?->status);
Assert::same('33600.00', $limit($o, 'child_bonus_income')?->limit); // 134 400 × 3/12
Assert::same('0.00', $r->childBonus);
Assert::true(count($r->breakdown) > 10);
Assert::true(in_array('social.min_base_main', array_map(static fn($p) => $p->key, $r->parameters), true));

// stav k jinému dni a odhad za celý rok
$jan = $overview($ctx, 2026, ['asOf' => '2026-01-31']);
Assert::same(1, $jan->months);
Assert::same('10000.00', $jan->income);
$proj = $overview($ctx, 2026, ['projection' => true]);
Assert::true($proj->projection);
Assert::same('50000.00', $proj->result?->income); // 12 500 / 3 × 12
Assert::same([], $proj->result?->prorated);
Assert::same('12500.00', $proj->income);

// validace
Assert::exception(fn() => $overview($ctx, 2027), ValidationFailed::class);
Assert::exception(fn() => $overview($ctx, 2026, ['asOf' => '2026-04-01']), ValidationFailed::class);
Assert::exception(fn() => $overview($ctx, 2026, ['asOf' => '2025-12-31']), ValidationFailed::class);
$e = Assert::exception(fn() => $save($ctx, 2026, ['activityMonths' => array_fill(0, 12, 'side')]), ValidationFailed::class);
Assert::same('sideActivityReason', $e->errors[0]->field);
$e = Assert::exception(fn() => $save($ctx, 2026, ['activityMonths' => ['main']]), ValidationFailed::class);
Assert::same('activityMonths', $e->errors[0]->field);
$e = Assert::exception(fn() => $save($ctx, 2026, ['otherIncomes' => [['kind' => 'other_s10', 'label' => 'X', 'income' => '1', 'withheldTax' => '5']]]), ValidationFailed::class);
Assert::same('otherIncomes.0.withheldTax', $e->errors[0]->field);
Assert::exception(fn() => $save($ctx, 2026, ['childrenCount' => 11]), ValidationFailed::class);

// vedlejší činnost s ostatním příjmem § 6
$o = $save($ctx, 2026, ['activityMonths' => array_fill(0, 12, 'side'), 'sideActivityReason' => 'employment', 'applyTaxpayerCredit' => false,
	'otherIncomes' => [['kind' => 'employment_s6', 'label' => 'Zaměstnání', 'income' => '480000', 'withheldTax' => '60000']]]);
Assert::false($o->result?->socialParticipation);
Assert::same('0.00', $o->result?->social);
Assert::same('29380.00', $o->result?->socialSideThreshold); // 117 521 × 3/12
Assert::same('employment', $o->profile?->sideActivityReason);
Assert::same('social_side_threshold', $limit($o, 'social_side_threshold')?->code);
Assert::null($limit($o, 'social_max_base'));
Assert::count(1, $o->profile?->otherIncomes ?? []);

// uzavřený rok s profilem → snapshot; další zobrazení čte snapshot
$o25 = $save($ctx, 2025, []);
Assert::notNull($o25->snapshot);
Assert::false($o25->snapshot?->outdated);
Assert::same(1, $o25->snapshot?->versions);
Assert::same('4000.00', $o25->result?->income);
Assert::same($o25->snapshot?->id, $overview($ctx, 2025)->snapshot?->id);

// dodatečná platba do 2025 → snapshot se nepřepíše, přehled nabídne přepočet s rozdílem
$pay($ctx, $a->id, '6000.00', '2025-12-28');
$o25 = $overview($ctx, 2025);
Assert::same('4000.00', $o25->result?->income);
Assert::true($o25->snapshot?->outdated);
Assert::same('10000.00', $o25->income);
Assert::notSame('0.00', $o25->snapshot?->netIncomeDifference);
$o25 = $s->get(RecalculateClosedYearHandler::class)->handle($ctx, 2025);
Assert::same('10000.00', $o25->result?->income);
Assert::false($o25->snapshot?->outdated);
Assert::same(2, $o25->snapshot?->versions);
// oprava profilu uzavřeného roku = nový snapshot
Assert::same(3, $save($ctx, 2025, ['childrenCount' => 2])->snapshot?->versions);
Assert::exception(fn() => $s->get(RecalculateClosedYearHandler::class)->handle($ctx, 2026), DomainError::class, 'tax.recalculate.not_closed');
Assert::exception(fn() => $s->get(RecalculateClosedYearHandler::class)->handle($ctx, 2024), DomainError::class, 'tax.recalculate.no_profile');

// rok bez legislativních parametrů: příjmy ano, výsledek a limity ne
$o24 = $save($ctx, 2024, []);
Assert::same('avg_wage', $o24->missingParameter?->key);
Assert::same('2024-12-31', $o24->missingParameter?->date);
Assert::null($o24->result);
Assert::same([], $o24->limits);
Assert::null($o24->snapshot);

// roky pro přepínač: aktuální a zpět do první faktury (2024 má profil)
Assert::same([2026, 2025, 2024], array_map(static fn($y) => $y->year, $s->get(ListTaxYearsQuery::class)->handle($ctx)));
Assert::same([true, true, true], array_map(static fn($y) => $y->hasProfile, $s->get(ListTaxYearsQuery::class)->handle($ctx)));

// legislativní parametry roku
$leg = $s->get(GetLegislationParametersQuery::class)->handle($ctx, 2026, ['legalForm' => 'individual']);
Assert::same([], $leg->missing);
Assert::same('individual', $leg->legalForm);
Assert::false(in_array('corporate.tax_rate', array_map(static fn($p) => $p->key, $leg->parameters), true));
Assert::same(['IncomeTaxRules2024Plus', 'SocialInsuranceRules2024Plus', 'HealthInsuranceRules2024Plus'], $leg->strategies);
$min = array_values(array_filter($leg->parameters, static fn($p) => $p->key === 'social.min_base_main'));
Assert::same(['social.min_base_main.2026-35'], array_map(static fn($p) => $p->id, $min));
Assert::contains('avg_wage', $s->get(GetLegislationParametersQuery::class)->handle($ctx, 2024, ['legalForm' => 'individual'])->missing);
Assert::exception(fn() => $s->get(GetLegislationParametersQuery::class)->handle($ctx, 2026, []), ValidationFailed::class);

// audit
$conn = $s->get(Doctrine\ORM\EntityManagerInterface::class)->getConnection();
Assert::true((int) $conn->fetchOne("SELECT COUNT(*) FROM audit_log WHERE account_id = ? AND action = 'tax_profile.saved'", [$ctx->accountId]) >= 4);
Assert::same(1, (int) $conn->fetchOne("SELECT COUNT(*) FROM audit_log WHERE account_id = ? AND action = 'tax_year.recalculated'", [$ctx->accountId]));

// izolace tenantů: jiný účet nevidí příjmy ani profil, cizí firma 404
$other = $s->newTenant('Jiná OSVČ');
$oo = $overview($other, 2026);
Assert::same('0.00', $oo->income);
Assert::null($oo->profile);
Assert::exception(fn() => $overview($other->withCompany($ctx->companyId()), 2026), NotFound::class);
Assert::exception(fn() => $save($other->withCompany($ctx->companyId()), 2026, []), NotFound::class);

// REST a MCP: stejný výsledek jako služba, scopes tax:read / tax:write
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$token = $oauth->clientCredentialsToken($ctx);
$cid = $ctx->companyId();
$rest = $http->rest('GET', "/companies/$cid/tax-years/2026?asOf=2026-01-31", $token);
Assert::same(200, $rest['status'], $rest['body']);
Assert::equal($overview($ctx, 2026, ['asOf' => '2026-01-31'])->toArray(), $rest['json']);
$put = $http->rest('PUT', "/companies/$cid/tax-years/2026/profile", $token, ['childrenCount' => 3]);
Assert::same(200, $put['status'], $put['body']);
Assert::same(3, $put['json']['profile']['childrenCount']);
Assert::same(422, $http->rest('PUT', "/companies/$cid/tax-years/2026/profile", $token, ['childrenCount' => 'x'])['status']);
Assert::same(422, $http->rest('GET', "/companies/$cid/tax-years/2030", $token)['status']);
Assert::same(200, $http->rest('POST', "/companies/$cid/tax-years/2025/recalculate", $token)['status']);
Assert::same([2026, 2025, 2024], array_column($http->rest('GET', "/companies/$cid/tax-years", $token)['json'], 'year'));
Assert::same(2026, $http->rest('GET', '/legislation/2026?legalForm=individual', $token)['json']['year']);
Assert::same(422, $http->rest('GET', '/legislation/2026', $token)['status']);
$readOnly = $oauth->clientCredentialsToken($ctx, ['invoices:read', 'tax:read']);
Assert::same(200, $http->rest('GET', "/companies/$cid/tax-years/2026", $readOnly)['status']);
Assert::same(403, $http->rest('PUT', "/companies/$cid/tax-years/2026/profile", $readOnly, [])['status']);
Assert::same(403, $http->rest('GET', "/companies/$cid/tax-years/2026", $oauth->clientCredentialsToken($ctx, ['invoices:read']))['status']);
Assert::exception(fn() => $s->get(GetTaxOverviewQuery::class)->handle(new App\Application\Shared\TenantContext($ctx->accountId, $ctx->userId, $cid,
	App\Model\Audit\AuditChannel::Api, null, ['invoices:read']), 2026), Forbidden::class);
$openapi = $http->rest('GET', '/openapi.json', null)['json'];
Assert::true(isset($openapi['paths']['/api/v1/companies/{companyId}/tax-years/{year}/profile']['put']));
Assert::true(isset($openapi['components']['schemas']['TaxOverviewDto']));

$init = $http->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
	'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1'],
]], $token);
$session = $init['headers']['mcp-session-id'] ?? null;
$http->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $session);
$tools = array_column($http->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $token, $session)['json']['result']['tools'], null, 'name');
foreach (['list_tax_years', 'get_tax_overview', 'save_tax_profile', 'recalculate_tax_year', 'get_legislation_parameters'] as $tool) {
	Assert::true(isset($tools[$tool]), $tool);
}
Assert::contains('ORIENTAČNÍ', $tools['get_tax_overview']['description']);
Assert::true($tools['get_tax_overview']['annotations']['readOnlyHint']);
$call = $http->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'get_tax_overview',
	'arguments' => ['companyId' => $cid, 'year' => 2026, 'asOf' => '2026-01-31']]], $token, $session)['json']['result'];
Assert::equal($rest['json']['income'], $call['structuredContent']['income']);
Assert::same(3, $call['structuredContent']['profile']['childrenCount']);


// právnická osoba: výnosy podle data plnění, uhrazeno z plateb, limity DPH a účetní jednotky; bez profilu a výpočtu
$s->clock()->set('2025-12-20 10:00:00');
$po = $s->newTenant('Daňová s.r.o.');
$s->get(UpdateCompanySettingsHandler::class)->handle($po, ['name' => 'Daňová s.r.o.', 'legalForm' => 'legal_entity']);
$e = $s->issued($po, ['issueDate' => '2025-12-20']);
$s->clock()->set('2026-01-05 10:00:00');
$pay($po, $e->id, '10000.00', '2026-01-05');
$s->clock()->set('2026-02-01 10:00:00');
$f = $s->issued($po, ['issueDate' => '2026-02-01', 'items' => [['name' => 'Konzultace', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '2500.00']]]);
$pay($po, $f->id, '2500.00', '2026-02-05');
$s->clock()->set('2026-03-01 12:00:00');

$p = $overview($po, 2026);
Assert::same('legal_entity', $p->legalForm);
Assert::same('2500.00', $p->turnover); // faktura z prosince 2025 patří výnosy do 2025, i když je uhrazená v lednu
Assert::same('12500.00', $p->income);
Assert::same(['0.00', '2500.00', '0.00'], array_map(static fn($m) => $m->amount, array_slice($p->revenueByMonth, 0, 3)));
Assert::same([true, true, true, false], array_map(static fn($m) => $m->counted, array_slice($p->revenueByMonth, 0, 4)));
Assert::null($p->profile);
Assert::null($p->result);
Assert::null($p->snapshot);
Assert::null($p->actualExpenses);
Assert::null($p->missingParameter);
Assert::same(['vat_turnover', 'vat_turnover_immediate', 'accounting_micro'], array_map(static fn($l) => $l->code, $p->limits));
Assert::same('21997500.00', $limit($p, 'accounting_micro')?->remaining);
$p25 = $overview($po, 2025);
Assert::same('10000.00', $p25->turnover);
Assert::same('0.00', $p25->income);
Assert::same('18000000.00', $limit($p25, 'accounting_micro')?->limit);
Assert::null($p25->snapshot);
// odhad za celý rok: výnosy / 3 × 12 = 10 000 pro limity, zobrazené výnosy skutečné
$pp = $overview($po, 2026, ['projection' => true]);
Assert::true($pp->projection);
Assert::same('2500.00', $pp->turnover);
Assert::same('10000.00', $limit($pp, 'vat_turnover')?->value);

// profil a přepočet jen pro fyzickou osobu
Assert::exception(fn() => $save($po, 2026, []), DomainError::class, 'tax.not_for_legal_form');
Assert::exception(fn() => $s->get(RecalculateClosedYearHandler::class)->handle($po, 2025), DomainError::class, 'tax.not_for_legal_form');
$poToken = $oauth->clientCredentialsToken($po);
$poRest = $http->rest('PUT', "/companies/{$po->companyId()}/tax-years/2026/profile", $poToken, []);
Assert::same(409, $poRest['status'], $poRest['body']);
Assert::same('tax.not_for_legal_form', $poRest['json']['code']);
Assert::equal($overview($po, 2026)->toArray(), $http->rest('GET', "/companies/{$po->companyId()}/tax-years/2026", $poToken)['json']);

// parametry roku právnické osoby: informační hodnoty a DPH, nic z OSVČ, žádná strategie
$legPo = $s->get(GetLegislationParametersQuery::class)->handle($po, 2026, ['legalForm' => 'legal_entity']);
$keys = array_map(static fn($p) => $p->key, $legPo->parameters);
Assert::same([], $legPo->missing);
Assert::same([], $legPo->strategies);
Assert::same(['corporate.tax_rate', 'corporate.dividend_withholding_rate', 'corporate.advance', 'corporate.return_deadline_months',
	'accounting.micro', 'accounting.small', 'vat.turnover_limit', 'vat.turnover_limit_immediate', 'vat.quarterly_turnover_limit',
	'vat.invoice_deadline_days', 'vat.kh_item_threshold', 'vat.identified_goods_limit'], $keys);
Assert::same(['individual', 'legal_entity'], $legPo->parameters[6]->legalForms);
$restPo = $http->rest('GET', '/legislation/2026?legalForm=legal_entity', $poToken);
Assert::same('legal_entity', $restPo['json']['legalForm']);
Assert::same($keys, array_column($restPo['json']['parameters'], 'key'));

// návrat na fyzickou osobu: přehled OSVČ, profil jde uložit
$s->get(UpdateCompanySettingsHandler::class)->handle($po, ['name' => 'Daňová OSVČ', 'legalForm' => 'individual']);
$back = $save($po, 2026, []);
Assert::same('individual', $back->legalForm);
Assert::notNull($back->result);
Assert::same('12500.00', $back->income);
