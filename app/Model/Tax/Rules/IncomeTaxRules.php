<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;


interface IncomeTaxRules extends Rules
{
	public function calculate(CalculationContext $c): IncomeTaxResult;
}
