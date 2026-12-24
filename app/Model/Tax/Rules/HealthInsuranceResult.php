<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use Brick\Money\Money;


final readonly class HealthInsuranceResult
{
	public function __construct(
		public Money $minimum,
		public Money $base,
		public Money $premium,
	) {
	}
}
