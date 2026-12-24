<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use App\Model\Company\LegalForm;
use App\Model\Legislation\RoundingRule;
use App\Model\Tax\ActivityType;
use App\Model\Tax\Amounts;
use App\Model\Tax\Proration;


/**
 * Sociální pojištění OSVČ od 2024: minimum = součet měsíčních minim za měsíce hlavní / vedlejší činnosti,
 * základ = max(55 % zisku, minimum) nejvýše do maxima; rok jen s vedlejší činností pod rozhodnou částkou = bez účasti.
 */
final class SocialInsuranceRules2024Plus implements SocialInsuranceRules
{
	public static function validFromYear(): int
	{
		return 2024;
	}


	public static function legalForm(): LegalForm
	{
		return LegalForm::Individual;
	}


	public function calculate(CalculationContext $c): SocialInsuranceResult
	{
		$p = $c->parameters;
		$b = $c->breakdown;
		$activity = $c->input->activity();
		$m = $c->proration->months;
		$main = $activity->count(ActivityType::Main, $m);
		$side = $activity->count(ActivityType::Side, $m);

		$minimum = Amounts::zero();
		$monthlyMain = null;
		$monthlySide = null;
		for ($month = 1; $month <= $m; $month++) {
			$type = $activity->at($month);
			if ($type === ActivityType::None) {
				continue;
			}
			$value = $p->monthly($type === ActivityType::Main ? 'social.min_base_main' : 'social.min_base_side', $month)->money();
			$type === ActivityType::Main ? $monthlyMain = $value : $monthlySide = $value;
			$minimum = $minimum->plus($value);
		}
		if (!$c->proration->isFull() && ($main + $side) > 0) {
			$b->prorated('social.minimum');
		}
		$b->add('social_minimum', $minimum, array_filter([
			'main' => $main, 'side' => $side, 'monthlyMain' => $monthlyMain, 'monthlySide' => $monthlySide,
		], static fn($v) => $v !== null), array_values(array_filter([$main > 0 ? 'social.min_base_main' : null, $side > 0 ? 'social.min_base_side' : null])));

		$zero = Amounts::zero();
		if ($main === 0 && $side === 0) {
			return new SocialInsuranceResult(false, $minimum, null, $zero, $b->add('social_none', $zero));
		}
		$threshold = null;
		if ($main === 0) {
			$annual = $p->get('social.side_threshold')->money();
			// rozhodná částka × (měsíce vedlejší činnosti / 12), HALF_UP na Kč
			$threshold = $b->add('social_side_threshold', (new Proration($side))->apply($annual),
				['threshold' => $annual, 'months' => $side, 'profit' => $c->profit], ['social.side_threshold']);
			if ($c->profit->isLessThan($threshold)) {
				return new SocialInsuranceResult(false, $minimum, $threshold, $zero, $b->add('social_below_threshold', $zero, ['threshold' => $threshold, 'profit' => $c->profit]));
			}
		}

		$share = $p->get('social.base_share')->decimal();
		$max = $p->get('social.max_base')->money();
		$base = $b->add('social_base', Amounts::min(Amounts::max(Amounts::times($c->profit, $share), $minimum), $max),
			['share' => $share, 'profit' => $c->profit, 'minimum' => $minimum, 'max' => $max], ['social.base_share', 'social.max_base']);
		$rate = $p->get('social.rate')->decimal();
		$premium = $b->add('social', RoundingRule::from($p->get('rounding.social'))->apply(Amounts::times($base, $rate)),
			['base' => $base, 'rate' => $rate], ['social.rate', 'rounding.social']);
		return new SocialInsuranceResult(true, $minimum, $threshold, $base, $premium);
	}
}
