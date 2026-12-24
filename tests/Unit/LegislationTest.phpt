<?php

/**
 * Legislativní parametry: výběr záznamu k datu a právní formě, zpětná změna (supersedes), „platí dál“, chybějící
 * parametr, integrita souborů (bez mezer a překryvů, vzorce = publikované hodnoty, povinné legal_forms), odvozené
 * kontrolní hodnoty 2026, strategie podle formy a limity právnické osoby.
 */

declare(strict_types=1);

use App\Infrastructure\Legislation\NeonLegislationRepository;
use App\Model\Company\LegalForm;
use App\Model\Legislation\LegislationSnapshot;
use App\Model\Company\VatStatus;
use App\Model\Tax\LimitEvaluator;
use App\Model\Tax\TaxCalculationRules;
use App\Model\Legislation\FormulaEvaluator;
use App\Model\Legislation\LegislationIntegrity;
use App\Model\Legislation\MissingLegislation;
use App\Model\Legislation\RoundingRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$dir = __DIR__ . '/../../config/legislation/cz';
$repo = new NeonLegislationRepository($dir, new Nette\Caching\Storages\MemoryStorage);
$at = static fn(string $date): DateTimeImmutable => new DateTimeImmutable($date);
$fo = LegalForm::Individual;
$po = LegalForm::LegalEntity;

// zpětná změna 2026: platí 35 % (zákon č. 90/2026 Sb.), původní záznam 40 % je superseded
$min = $repo->get('social.min_base_main', $at('2026-03-01'), $fo);
Assert::same('17139', $min->value);
Assert::same('avg_wage * 0.35', $min->formula);
Assert::same('social.min_base_main.2026-40', $min->supersedes);
Assert::contains('90/2026', $min->legalRef);
$old = array_values(array_filter($repo->all(), static fn($v) => $v->identity() === 'social.min_base_main.2026-40'))[0];
Assert::true($old->superseded);
Assert::same('19587', $old->value);

// výběr k datu
Assert::same('16295', $repo->get('social.min_base_main', $at('2025-12-31'), $fo)->value);
Assert::same('46557', $repo->get('avg_wage', $at('2025-06-30'), $fo)->value);
Assert::same('48967', $repo->get('avg_wage', $at('2026-01-01'), $fo)->value);

// platí dál: záznam bez valid_to se použije i pro rok 2027
Assert::same('48967', $repo->get('avg_wage', $at('2027-06-01'), $fo)->value);
Assert::same('0.15', $repo->get('tax_rate_basic', $at('2027-06-01'), $fo)->value);

// chybějící parametr → výjimka s klíčem a datem
$e = Assert::exception(fn() => $repo->get('avg_wage', $at('2024-06-01'), $fo), MissingLegislation::class);
Assert::same('avg_wage', $e->key);
Assert::same(['key' => 'avg_wage', 'date' => '2024-06-01', 'year' => 2024], $e->params);
Assert::exception(fn() => $repo->get('neexistuje', $at('2026-01-01'), $fo), MissingLegislation::class);

// integrita souborů repozitáře
Assert::same([], LegislationIntegrity::check($repo));

// odvozené hodnoty 2026 = publikované
$y = $at('2026-06-01');
$premium = static fn(string $base, string $rate): string => (string) BigDecimal::of($base)->multipliedBy($rate)->toScale(0, RoundingMode::Ceiling);
Assert::same('5005', $premium($repo->get('social.min_base_main', $y, $fo)->value, $repo->get('social.rate', $y, $fo)->value));
Assert::same('1574', $premium($repo->get('social.min_base_side', $y, $fo)->value, $repo->get('social.rate', $y, $fo)->value));
Assert::same('3306', $premium($repo->get('health.min_base_main', $y, $fo)->value, $repo->get('health.rate', $y, $fo)->value));
Assert::same('1762812', $repo->get('tax_high_threshold', $y, $fo)->value);
Assert::same('2350416', $repo->get('social.max_base', $y, $fo)->value);
Assert::same('9794', (string) $repo->get('social.side_threshold', $y, $fo)->decimal()->dividedBy(12, 0, RoundingMode::Ceiling));
Assert::same('24483.50', $repo->get('health.min_base_main', $y, $fo)->value);
Assert::same(['rate' => '0.60', 'cap' => '1200000'], $repo->get('flat_expense.trade_60', $y, $fo)->value);

// právní forma: parametry OSVČ právnická osoba nemá, DPH je sdílené, PO má vlastní informační parametry
Assert::exception(fn() => $repo->get('credit.taxpayer', $y, $po), MissingLegislation::class);
Assert::exception(fn() => $repo->get('social.min_base_main', $y, $po), MissingLegislation::class);
Assert::exception(fn() => $repo->get('corporate.tax_rate', $y, $fo), MissingLegislation::class);
Assert::same($repo->get('vat.turnover_limit', $y, $fo), $repo->get('vat.turnover_limit', $y, $po));
Assert::same('0.21', $repo->get('corporate.tax_rate', $y, $po)->value);
Assert::same('0.15', $repo->get('corporate.dividend_withholding_rate', $y, $po)->value);
Assert::same(['none_up_to' => '30000', 'semiannual_up_to' => '150000', 'semiannual_share' => '0.40', 'quarterly_share' => '0.25'],
	$repo->get('corporate.advance', $y, $po)->value);
Assert::same('18000000', (string) $repo->get('accounting.micro', $at('2025-06-01'), $po)->field('turnover'));
Assert::same('22000000', (string) $repo->get('accounting.micro', $y, $po)->field('turnover'));
Assert::same('240000000', (string) $repo->get('accounting.small', $y, $po)->field('turnover'));
Assert::same([], LegislationSnapshot::monthlyKeys($po));
Assert::false(in_array('credit.taxpayer', LegislationSnapshot::annualKeys($po), true));
Assert::true(in_array('vat.turnover_limit', LegislationSnapshot::annualKeys($po), true));
Assert::same(['individual'], $repo->get('avg_wage', $y, $fo)->toArray()['legalForms']);

// strategie podle formy: OSVČ dnešní trojice, právnická osoba žádná
$rules = new TaxCalculationRules;
Assert::same(['IncomeTaxRules2024Plus', 'SocialInsuranceRules2024Plus', 'HealthInsuranceRules2024Plus'], $rules->names(2026, $fo));
Assert::same([], $rules->names(2026, $po));
Assert::exception(fn() => $rules->incomeTax(2026, $po), MissingLegislation::class);

// limity právnické osoby: DPH jen neplátce, mikro účetní jednotka, malá až od 80 % mikro
$entity = LegislationSnapshot::load($repo, 2026, $at('2026-12-31'), $po);
$codes = static fn(array $limits): array => array_map(static fn($l) => $l->code . ':' . $l->status(), $limits);
$limits = new LimitEvaluator;
Assert::same(['vat_turnover:near', 'vat_turnover_immediate:ok', 'accounting_micro:ok'], $codes($limits->evaluateEntity($entity, Money::of(1700000, 'CZK'), VatStatus::None)));
Assert::same(['vat_quarterly:ok', 'accounting_micro:ok'], $codes($limits->evaluateEntity($entity, Money::of(1700000, 'CZK'), VatStatus::Payer)));
Assert::same(['vat_quarterly:exceeded', 'accounting_micro:near', 'accounting_small:ok'], $codes($limits->evaluateEntity($entity, Money::of(20000000, 'CZK'), VatStatus::Payer)));
Assert::same(['vat_quarterly:exceeded', 'accounting_micro:exceeded', 'accounting_small:ok'], $codes($limits->evaluateEntity(
	LegislationSnapshot::load($repo, 2025, $at('2025-12-31'), $po), Money::of(20000000, 'CZK'), VatStatus::Payer)));
Assert::same(['vat_turnover:near', 'vat_turnover_immediate:ok', 'accounting_micro:ok'], $codes($limits->evaluateEntity($entity, Money::of(1700000, 'CZK'), VatStatus::Identified)));

// vzorce a zaokrouhlení
$eval = new FormulaEvaluator;
$vars = ['a' => BigDecimal::of('10'), 'b' => BigDecimal::of('3')];
Assert::same('16', (string) $eval->evaluate('(a + b) * 2 - 10 / 1', 'ceil', static fn(string $k) => $vars[$k]));
Assert::same('3.33', (string) $eval->evaluate('a / b', null, static fn(string $k) => $vars[$k]));
Assert::exception(fn() => $eval->evaluate('a ; b', null, static fn(string $k) => $vars[$k]), InvalidArgumentException::class);
$rule = RoundingRule::from($repo->get('rounding.tax_base', $y, $fo));
Assert::same('510400.00', (string) $rule->apply(Money::of('510499.99', 'CZK'))->getAmount());
Assert::same('17161.00', (string) RoundingRule::from($repo->get('rounding.tax', $y, $fo))->apply(Money::of('17160.01', 'CZK'))->getAmount());

// integrita odhalí překryv, mezeru, chybný vzorec a nahrazený záznam bez náhrady; vzorec bez publikované hodnoty se dopočítá
$tmp = __DIR__ . '/../temp/legislation-' . getmypid();
@mkdir($tmp, 0o777, true);
file_put_contents("$tmp/test.neon", <<<'NEON'
	- {key: a, legal_forms: [individual], value: 10, valid_from: '2025-01-01', valid_to: '2025-12-31', legal_ref: x}
	- {key: a, legal_forms: [individual], value: 20, valid_from: '2025-06-01', legal_ref: x}
	- {key: b, legal_forms: [individual], value: 1, valid_from: '2025-01-01', valid_to: '2025-03-31', legal_ref: x}
	- {key: b, legal_forms: [individual], value: 2, valid_from: '2025-05-01', legal_ref: x}
	- {key: c, legal_forms: [individual], formula: 'b * 3', published: 4, valid_from: '2025-01-01', legal_ref: x}
	- {key: d, legal_forms: [individual], formula: 'b * 3', round: ceil, valid_from: '2025-01-01', legal_ref: x}
	- {id: e1, key: e, legal_forms: [individual], value: 1, valid_from: '2025-01-01', legal_ref: x, superseded: true}
	- {key: e, legal_forms: [individual], value: 2, valid_from: '2025-01-01', legal_ref: x}
	- {key: f, legal_forms: [individual], value: 1, valid_from: '2025-01-01', legal_ref: x}
	- {key: f, legal_forms: [legal_entity], value: 2, valid_from: '2025-01-01', legal_ref: x}
	NEON);
$bad = new NeonLegislationRepository($tmp);
$errors = LegislationIntegrity::check($bad);
Assert::count(4, $errors, implode("\n", $errors));
Assert::match('%A?%a (individual): překryv%A?%', implode("\n", $errors));
Assert::match('%A?%b (individual): mezera%A?%', implode("\n", $errors));
Assert::match('%A?%vzorec b * 3 dává 3.00, publikováno 4%A?%', implode("\n", $errors));
Assert::match('%A?%e1: superseded bez záznamu%A?%', implode("\n", $errors));
Assert::same('3', $bad->get('d', $at('2025-02-01'), $fo)->value);
Assert::exception(fn() => $bad->get('a', $at('2025-07-01'), $fo), LogicException::class);
// stejný klíč pro různé formy se nepřekrývá
Assert::same('1', $bad->get('f', $at('2025-02-01'), $fo)->value);
Assert::same('2', $bad->get('f', $at('2025-02-01'), $po)->value);

// záznam bez legal_forms (nebo s neznámou formou) je chyba konfigurace
file_put_contents("$tmp/test.neon", "- {key: a, value: 1, valid_from: '2025-01-01', legal_ref: x}\n");
Assert::exception(fn() => (new NeonLegislationRepository($tmp))->all(), UnexpectedValueException::class, '%a%legal_forms%a%');
file_put_contents("$tmp/test.neon", "- {key: a, legal_forms: [osvc], value: 1, valid_from: '2025-01-01', legal_ref: x}\n");
Assert::exception(fn() => (new NeonLegislationRepository($tmp))->all(), UnexpectedValueException::class, '%a%legal_forms%a%');
Nette\Utils\FileSystem::delete($tmp);

// DPH: sazby v čase (sloučení snížených sazeb k 1. 1. 2024), lhůta, limit čtvrtletního období (2025: 15 mil.)
$vatRates = new App\Model\Legislation\VatRates($repo);
$rates = static fn(string $date): array => array_map(static fn($r) => $r->rate, $vatRates->at($at($date)));
Assert::same(['21', '15', '10', '0'], $rates('2023-12-31'));
Assert::same(['21', '12', '0'], $rates('2024-01-01'));
Assert::same(['21', '12', '0'], $rates('2030-06-01')); // platí dál
Assert::same(['21', '15', '0'], $rates('2014-06-01')); // druhá snížená sazba až od 2015
Assert::true($vatRates->isValidAt('21.00', $at('2026-03-01')));
Assert::true($vatRates->isValidAt(BigDecimal::of('12'), $at('2026-03-01')));
Assert::false($vatRates->isValidAt('15', $at('2026-03-01')));
Assert::true($vatRates->isValidAt('15', $at('2023-06-30')));
Assert::false($vatRates->isValidAt('12', $at('2023-06-30')));
Assert::same(['21', '12', '0', '15', '10'], $vatRates->allRates());
Assert::same('reduced', $vatRates->at($at('2026-03-01'))[1]->kind);
Assert::same('15', (string) $vatRates->parameter('vat.invoice_deadline_days', $at('2026-03-01')));
Assert::same('10000000', (string) $vatRates->parameter('vat.quarterly_turnover_limit', $at('2024-12-31')));
Assert::same('15000000', (string) $vatRates->parameter('vat.quarterly_turnover_limit', $at('2025-01-01')));
Assert::same('10000', (string) $vatRates->parameter('vat.kh_item_threshold', $at('2026-03-01')));
Assert::true(in_array('vat.quarterly_turnover_limit', LegislationSnapshot::annualKeys($po), true));
