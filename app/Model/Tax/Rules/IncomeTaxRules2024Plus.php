<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use App\Model\Company\LegalForm;
use App\Model\Legislation\RoundingRule;
use App\Model\Tax\Amounts;
use App\Model\Tax\OtherIncome;
use App\Model\Tax\OtherIncomeKind;
use Brick\Money\Money;


/**
 * Daň z příjmů FO od 2024: základ = zisk § 7 + ostatní příjmy, odpočty (úroky, penzijní produkty se společným
 * limitem a prahem DPS), sazby 15 % / 23 %, sleva na poplatníka, zvýhodnění na děti s bonusem, sražené zálohy § 6.
 */
final class IncomeTaxRules2024Plus implements IncomeTaxRules
{
	public static function validFromYear(): int
	{
		return 2024;
	}


	public static function legalForm(): LegalForm
	{
		return LegalForm::Individual;
	}


	public function calculate(CalculationContext $c): IncomeTaxResult
	{
		$p = $c->parameters;
		$b = $c->breakdown;
		$in = $c->input;

		// ostatní příjmy (roční částky poměrně, „skutečná k datu“ beze změny)
		$otherBase = Amounts::zero();
		$employmentIncome = Amounts::zero();
		$withheld = Amounts::zero();
		foreach ($in->otherIncomes as $other) {
			$income = $this->otherAmount($c, $other, $other->income);
			if ($other->kind === OtherIncomeKind::EmploymentS6) {
				$employmentIncome = $employmentIncome->plus($income);
				$otherBase = $otherBase->plus($income);
				$withheld = $withheld->plus($this->otherAmount($c, $other, $other->withheldTax));
			} else {
				$otherBase = $otherBase->plus(Amounts::nonNegative($income->minus($this->otherAmount($c, $other, $other->expenses))));
			}
		}
		if ($in->otherIncomes !== []) {
			$b->add('other_income', $otherBase, ['employment' => $employmentIncome, 'other' => $otherBase->minus($employmentIncome)]);
		}
		$base = $b->add('tax_base_gross', $c->profit->plus($otherBase), ['profit' => $c->profit, 'other' => $otherBase]);

		// nezdanitelné části
		// limity se poměrují jen u zadaných částek (poznámka o poměrném rozpočtu pak nemate)
		$prorate = static fn(Money $limit, Money $amount, string $code): Money => $amount->isZero() ? $limit : $c->prorate($limit, $code);
		$mortgageParam = $p->get('deduction.mortgage');
		$mortgageAmount = $c->prorate($in->mortgageInterest(), 'deduction.mortgage');
		$mortgageCap = $prorate($mortgageParam->fieldMoney($in->mortgageContractBefore2021 ? 'limit_before_2021' : 'limit'), $in->mortgageInterest(), 'deduction.mortgage');
		$mortgage = Amounts::min($mortgageAmount, $mortgageCap);
		$retirementInput = $in->retirementDps()->plus($in->retirementDipLife());
		$threshold = $prorate($p->get('deduction.retirement_dps_threshold')->money(), $retirementInput, 'deduction.retirement');
		$dpsAmount = $c->prorate($in->retirementDps(), 'deduction.retirement');
		$dipAmount = $c->prorate($in->retirementDipLife(), 'deduction.retirement');
		$retirementCap = $prorate($p->get('deduction.retirement')->money(), $retirementInput, 'deduction.retirement');
		$dps = Amounts::nonNegative($dpsAmount->minus($threshold));
		$retirement = Amounts::min($dps->plus($dipAmount), $retirementCap);
		if (!$mortgage->isZero() || !$in->mortgageInterest()->isZero()) {
			$b->add('deduction_mortgage', $mortgage, ['amount' => $mortgageAmount, 'cap' => $mortgageCap], ['deduction.mortgage']);
		}
		if (!$in->retirementDps()->isZero() || !$in->retirementDipLife()->isZero()) {
			$b->add('deduction_retirement', $retirement, ['dps' => $dpsAmount, 'threshold' => $threshold, 'dip' => $dipAmount, 'cap' => $retirementCap],
				['deduction.retirement_dps_threshold', 'deduction.retirement']);
		}
		$deductions = $b->add('deductions', Amounts::min($mortgage->plus($retirement), $base), ['mortgage' => $mortgage, 'retirement' => $retirement, 'base' => $base]);
		$taxBase = $b->add('tax_base', RoundingRule::from($p->get('rounding.tax_base'))->apply($base->minus($deductions)),
			['base' => $base, 'deductions' => $deductions], ['rounding.tax_base']);

		// daň 15 % / 23 % (hranice je roční, nepoměruje se)
		$basic = $p->get('tax_rate_basic')->decimal();
		$high = $p->get('tax_rate_high')->decimal();
		$limit = $p->get('tax_high_threshold')->money();
		$raw = Amounts::times(Amounts::min($taxBase, $limit), $basic)
			->plus(Amounts::times(Amounts::nonNegative($taxBase->minus($limit)), $high));
		$tax = $b->add('tax', RoundingRule::from($p->get('rounding.tax'))->apply($raw),
			['taxBase' => $taxBase, 'basic' => $basic, 'high' => $high, 'threshold' => $limit],
			['tax_rate_basic', 'tax_rate_high', 'tax_high_threshold', 'rounding.tax']);

		// sleva na poplatníka – nejvýše do nuly
		$taxpayerCredit = Amounts::zero();
		if ($in->applyTaxpayerCredit) {
			$credit = $c->prorate($p->get('credit.taxpayer')->money(), 'credit.taxpayer');
			$taxpayerCredit = $b->add('credit_taxpayer', Amounts::min($credit, $tax), ['credit' => $credit, 'tax' => $tax], ['credit.taxpayer']);
		}
		$afterTaxpayer = $tax->minus($taxpayerCredit);

		// daňové zvýhodnění na děti: sleva, přebytek = bonus při splnění podmínky příjmů
		$childBenefit = Amounts::zero();
		$childCredit = Amounts::zero();
		$bonus = Amounts::zero();
		$bonusIncome = $c->income->plus($employmentIncome);
		$bonusMin = $in->childrenCount > 0
			? $c->prorate($p->get('child_bonus_min_income')->money(), 'child_bonus_min_income')
			: $c->proration->apply($p->get('child_bonus_min_income')->money());
		if ($in->childrenCount > 0) {
			$annual = Amounts::zero();
			for ($i = 1; $i <= $in->childrenCount; $i++) {
				$annual = $annual->plus($p->get('credit.child_' . min($i, 3))->money());
			}
			$childBenefit = $b->add('child_benefit', $c->prorate($annual, 'credit.children'), ['count' => $in->childrenCount],
				array_slice(['credit.child_1', 'credit.child_2', 'credit.child_3'], 0, min($in->childrenCount, 3)));
			$childCredit = $b->add('child_credit', Amounts::min($childBenefit, $afterTaxpayer), ['benefit' => $childBenefit, 'tax' => $afterTaxpayer]);
			$excess = $childBenefit->minus($childCredit);
			$bonus = $b->add('child_bonus', $bonusIncome->isGreaterThanOrEqualTo($bonusMin) ? $excess : Amounts::zero(),
				['excess' => $excess, 'income' => $bonusIncome, 'min' => $bonusMin], ['child_bonus_min_income']);
		}
		if (!$withheld->isZero()) {
			$b->add('withheld_tax', $withheld);
		}
		$final = $b->add('tax_final', $afterTaxpayer->minus($childCredit)->minus($bonus)->minus($withheld), [
			'tax' => $tax, 'taxpayer' => $taxpayerCredit, 'childCredit' => $childCredit, 'bonus' => $bonus, 'withheld' => $withheld,
		]);

		return new IncomeTaxResult($otherBase, $base, $deductions, $taxBase, $tax, $taxpayerCredit, $childBenefit, $childCredit, $bonus,
			$withheld, $final, $bonusIncome, $bonusMin);
	}


	private function otherAmount(CalculationContext $c, OtherIncome $other, Money $annual): Money
	{
		return $other->actualToDate ? $annual : $c->prorate($annual, 'other_income');
	}
}
