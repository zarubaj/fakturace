<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;


interface SocialInsuranceRules extends Rules
{
	public function calculate(CalculationContext $c): SocialInsuranceResult;
}
