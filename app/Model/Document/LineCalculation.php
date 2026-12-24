<?php

declare(strict_types=1);

namespace App\Model\Document;

use Brick\Math\BigDecimal;
use Brick\Money\Money;


final readonly class LineCalculation
{
	public function __construct(
		public Money $lineTotal,
		public ?BigDecimal $vatRate,
		public ?Money $vatAmount,
		public Money $lineTotalWithVat,
	) {
	}
}
