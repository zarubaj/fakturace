<?php

/**
 * TaxYearCalculator: závazné kontrolní příklady A–E (na korunu), paušál nad stropem, daňový bonus
 * a jeho podmínka, smíšený rok hlavní/vedlejší, ostatní příjmy § 6 / § 10, poměrné rozpočítání a rozpis.
 */

declare(strict_types=1);

use App\Infrastructure\Legislation\NeonLegislationRepository;
use App\Model\Legislation\LegislationSnapshot;
use App\Model\Tax\ActivityMonths;
use App\Model\Tax\ActivityType;
use App\Model\Tax\OtherIncome;
use App\Model\Tax\OtherIncomeKind;
use App\Model\Tax\TaxYearCalculator;
use App\Model\Tax\TaxYearInput;
use App\Model\Tax\TaxYearResult;
use Brick\Money\Money;
use App\Model\Company\LegalForm;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$repo = new NeonLegislationRepository(__DIR__ . '/../../config/legislation/cz');
$calc = new TaxYearCalculator;
$czk = static fn(int|string $amount): Money => Money::of($amount, 'CZK');
$run = static function (int $year, int|string $income, array $profile = [], int $months = 12, ?string $at = null) use ($repo, $calc, $czk): TaxYearResult {
	$input = new TaxYearInput(
		year: $year,
		months: $months,
		income: $czk($income),
		applyTaxpayerCredit: $profile['credit'] ?? true,
		childrenCount: $profile['children'] ?? 0,
		otherIncomes: $profile['other'] ?? [],
		mortgageInterest: $czk($profile['mortgage'] ?? 0),
		mortgageContractBefore2021: $profile['before2021'] ?? false,
		retirementDps: $czk($profile['dps'] ?? 0),
		retirementDipLife: $czk($profile['dip'] ?? 0),
		activity: $profile['activity'] ?? ActivityMonths::wholeYear(),
	);
	$snapshot = LegislationSnapshot::load($repo, $year, new DateTimeImmutable($at ?? "$year-12-31"), LegalForm::Individual, $months);
	return $calc->calculate($input, $snapshot);
};
$amount = static fn(Money $m): string => (string) $m->getAmount();
$check = static function (TaxYearResult $r, array $expected) use ($amount): void {
	foreach ($expected as $field => $value) {
		$actual = match ($field) {
			'expenses' => $r->expenses, 'profit' => $r->profit, 'taxBase' => $r->incomeTax->taxBase,
			'tax' => $r->incomeTax->tax, 'social' => $r->social->premium, 'socialMin' => $r->social->minimum,
			'health' => $r->health->premium, 'healthMin' => $r->health->minimum, 'net' => $r->netIncome,
			'bonus' => $r->incomeTax->childBonus, 'credit' => $r->incomeTax->taxpayerCredit,
		};
		Assert::same(number_format((float) $value, 2, '.', ''), $amount($actual), $field);
	}
};

// A: 2026, hlavní celý rok, příjmy 800 000, sleva na poplatníka
$check($run(2026, 800000), [
	'expenses' => 480000, 'profit' => 320000, 'tax' => 17160, 'socialMin' => 205668, 'social' => 60056,
	'healthMin' => 293802, 'health' => 39664, 'net' => 683120,
]);

// B: 2026, hlavní, příjmy 1 500 000, 2 děti, úroky 80 000, DPS 30 000
$b = $run(2026, 1500000, ['children' => 2, 'mortgage' => 80000, 'dps' => 30000]);
$check($b, ['expenses' => 900000, 'profit' => 600000, 'taxBase' => 510400, 'tax' => 8196, 'social' => 96360, 'health' => 40500, 'net' => 1354944]);
Assert::same('89600.00', $amount($b->incomeTax->deductions));
Assert::same('76560.00', $amount($b->incomeTax->taxBeforeCredits));
Assert::same('37524.00', $amount($b->incomeTax->childCredit));

// C: 2026, vedlejší celý rok, příjmy 250 000 – pod rozhodnou částkou bez sociálního
$c = $run(2026, 250000, ['activity' => ActivityMonths::wholeYear(ActivityType::Side)]);
$check($c, ['expenses' => 150000, 'profit' => 100000, 'tax' => 0, 'social' => 0, 'health' => 6750, 'net' => 243250]);
Assert::false($c->social->participation);
Assert::same('117521.00', $amount($c->social->sideThreshold ?? $c->profit));

// D: 2026 neuzavřený, ke dni 8. 11. (m = 11), hlavní, příjmy 700 000
$d = $run(2026, 700000, [], 11, '2026-11-08');
$check($d, ['expenses' => 420000, 'profit' => 280000, 'credit' => 28270, 'tax' => 13730, 'socialMin' => 188529, 'social' => 55051,
	'healthMin' => '269318.50', 'health' => 36358, 'net' => 594861]);
// poměrně jen to, co se v roce uplatní (bez dětí a odpočtů se jejich limity v poznámce neuvádějí)
Assert::same(['credit.taxpayer', 'social.minimum', 'health.minimum'], $d->prorated);

// E: 2025, hlavní, příjmy 800 000
$check($run(2025, 800000), ['expenses' => 480000, 'profit' => 320000, 'tax' => 17160, 'socialMin' => 195540, 'social' => 57098,
	'healthMin' => 279342, 'health' => 37712, 'net' => 688030]);

// paušál nad stropem
$check($run(2026, 2500000), ['expenses' => 1200000, 'profit' => 1300000]);

// bonus: 1 dítě, příjmy 120 000 → pod 134 400 bonus propadá; 200 000 → bonus = zvýhodnění − daň
$check($run(2026, 120000, ['children' => 1]), ['bonus' => 0, 'tax' => 0]);
$bonus = $run(2026, 200000, ['children' => 1]);
// zisk 80 000 → daň 12 000 − sleva 30 840 = 0, zvýhodnění 15 204 celé jako bonus
$check($bonus, ['bonus' => 15204, 'tax' => -15204]);

// smíšený rok: leden–červen vedlejší, červenec–prosinec hlavní
$mixed = $run(2026, 600000, ['activity' => ActivityMonths::fromArray([...array_fill(0, 6, 'side'), ...array_fill(0, 6, 'main')])]);
$check($mixed, ['socialMin' => 6 * 5387 + 6 * 17139, 'healthMin' => '146901.00']);
Assert::true($mixed->social->participation);
Assert::null($mixed->social->sideThreshold);

// vedlejší nad rozhodnou částkou: platí z 55 % zisku, min. 12 × 5 387
$side = $run(2026, 400000, ['activity' => ActivityMonths::wholeYear(ActivityType::Side)]);
Assert::true($side->social->participation);
// zisk 160 000 × 55 % = 88 000 > minimum 64 644 → 88 000 × 29,2 % = 25 696
$check($side, ['socialMin' => 12 * 5387, 'social' => 25696]);

// § 6 zaměstnání: hrubý příjem do základu, sražené zálohy se odečtou od daně; § 10 se ztrátou nepřispívá
$other = $run(2026, 600000, ['credit' => false, 'other' => [
	new OtherIncome(OtherIncomeKind::EmploymentS6, 'Zaměstnání', $czk(300000), $czk(0), $czk(30000)),
	new OtherIncome(OtherIncomeKind::OtherS10, 'Prodej', $czk(50000), $czk(60000), $czk(0)),
]]);
// zisk 240 000 + 300 000 = 540 000 → daň 81 000 − 30 000; pojistné jen ze zisku § 7
$check($other, ['taxBase' => 540000, 'tax' => 51000, 'social' => 60056, 'health' => 39664]);
Assert::exception(fn() => new OtherIncome(OtherIncomeKind::OtherS10, 'X', $czk(1), $czk(0), $czk(5)), App\Model\Shared\DomainError::class, 'tax.other_income.withheld_only_employment');

// 23 % nad hranicí 1 762 812 a max. vyměřovací základ SP
$high = $run(2026, 6000000);
// zisk 4 800 000: 15 % × 1 762 812 + 23 % × 3 037 188 = 264 421,80 + 698 553,24 → 962 976 − 30 840
$check($high, ['profit' => 4800000, 'tax' => 932136, 'social' => 686322]);
Assert::same('2350416.00', $amount($high->social->base));

// stropy odpočtů: DPS nad 20 400 + DIP max. 48 000, úroky ze smlouvy do 2020 max. 300 000
$caps = $run(2026, 3000000, ['dps' => 100000, 'dip' => 10000, 'mortgage' => 400000, 'before2021' => true]);
Assert::same('348000.00', $amount($caps->incomeTax->deductions));
$caps = $run(2026, 3000000, ['mortgage' => 400000]);
Assert::same('150000.00', $amount($caps->incomeTax->deductions));

// neuzavřený rok: prahy a stropy odpočtů i ostatní příjmy poměrně, „skutečná částka k datu“ ne
$open = $run(2026, 600000, ['dps' => 30000, 'other' => [
	new OtherIncome(OtherIncomeKind::OtherS10, 'Nájem', $czk(120000), $czk(0), $czk(0)),
	new OtherIncome(OtherIncomeKind::OtherS10, 'Prodej', $czk(10000), $czk(0), $czk(0), actualToDate: true),
]], 6, '2026-06-30');
// DPS 15 000 − práh 10 200 = 4 800; ostatní 60 000 + 10 000
Assert::same('70000.00', $amount($open->incomeTax->otherIncomeBase));
Assert::same('4800.00', $amount($open->incomeTax->deductions));
Assert::contains('other_income', $open->prorated);

// rozpis: každý krok s kódem a parametry, otisk pravidel a strategie
$a = $run(2026, 800000);
$codes = array_map(static fn($l) => $l->code, $a->breakdown);
Assert::same(['income', 'expenses', 'profit', 'tax_base_gross', 'deductions', 'tax_base', 'tax', 'credit_taxpayer', 'tax_final',
	'social_minimum', 'social_base', 'social', 'health_minimum', 'health_base', 'health', 'net_income'], $codes);
Assert::same(['IncomeTaxRules2024Plus', 'SocialInsuranceRules2024Plus', 'HealthInsuranceRules2024Plus'], $a->strategies);
Assert::match('%h%', $a->rulesFingerprint);
Assert::same(64, strlen($a->rulesFingerprint));
Assert::same($a->rulesFingerprint, $run(2026, 900000)->rulesFingerprint);
Assert::notSame($a->rulesFingerprint, $run(2025, 800000)->rulesFingerprint);
Assert::contains('social.min_base_main.2026-35', array_map(static fn($v) => $v->identity(), $a->parameters));
Assert::same('85.4', $a->toArray()['netShare']);

// rok bez parametrů a strategií
Assert::exception(fn() => $run(2024, 100000), App\Model\Legislation\MissingLegislation::class, 'legislation.missing');
Assert::exception(fn() => $calc->calculate(new TaxYearInput(2023, 12, $czk(1)), LegislationSnapshot::load($repo, 2026, new DateTimeImmutable('2026-12-31'), LegalForm::Individual)),
	App\Model\Legislation\MissingLegislation::class);
