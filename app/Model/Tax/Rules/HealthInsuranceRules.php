<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;


interface HealthInsuranceRules extends Rules
{
	public function calculate(CalculationContext $c): HealthInsuranceResult;
}
