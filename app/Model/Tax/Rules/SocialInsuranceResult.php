<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use Brick\Money\Money;


final readonly class SocialInsuranceResult
{
	public function __construct(
		/** false = vedlejší činnost pod rozhodnou částkou (nebo žádná činnost) – účast nevzniká */
		public bool $participation,
		public Money $minimum,
		/** rozhodná částka za měsíce vedlejší činnosti (jen rok bez hlavní činnosti) */
		public ?Money $sideThreshold,
		public Money $base,
		public Money $premium,
	) {
	}
}
