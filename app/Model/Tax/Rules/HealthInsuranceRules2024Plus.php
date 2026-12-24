<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use App\Model\Company\LegalForm;
use App\Model\Legislation\RoundingRule;
use App\Model\Tax\ActivityType;
use App\Model\Tax\Amounts;


/**
 * Zdravotní pojištění OSVČ: minimum = součet měsíčních minim jen za měsíce hlavní činnosti (vedlejší minimum nemá),
 * základ = max(50 % zisku, minimum); z vedlejší činnosti se platí vždy z reálného zisku.
 */
final class HealthInsuranceRules2024Plus implements HealthInsuranceRules
{
	public static function validFromYear(): int
	{
		return 2024;
	}


	public static function legalForm(): LegalForm
	{
		return LegalForm::Individual;
	}


	public function calculate(CalculationContext $c): HealthInsuranceResult
	{
		$p = $c->parameters;
		$b = $c->breakdown;
		$activity = $c->input->activity();
		$m = $c->proration->months;
		$main = $activity->count(ActivityType::Main, $m);

		$minimum = Amounts::zero();
		$monthly = null;
		for ($month = 1; $month <= $m; $month++) {
			if ($activity->at($month) === ActivityType::Main) {
				$monthly = $p->monthly('health.min_base_main', $month)->money();
				$minimum = $minimum->plus($monthly);
			}
		}
		if (!$c->proration->isFull() && $main > 0) {
			$b->prorated('health.minimum');
		}
		$b->add('health_minimum', $minimum, array_filter(['main' => $main, 'monthly' => $monthly], static fn($v) => $v !== null),
			$main > 0 ? ['health.min_base_main'] : []);

		$share = $p->get('health.base_share')->decimal();
		$base = $b->add('health_base', Amounts::max(Amounts::times($c->profit, $share), $minimum),
			['share' => $share, 'profit' => $c->profit, 'minimum' => $minimum], ['health.base_share']);
		$rate = $p->get('health.rate')->decimal();
		$premium = $b->add('health', RoundingRule::from($p->get('rounding.health'))->apply(Amounts::times($base, $rate)),
			['base' => $base, 'rate' => $rate], ['health.rate', 'rounding.health']);
		return new HealthInsuranceResult($minimum, $base, $premium);
	}
}
