<?php

declare(strict_types=1);

namespace App\Model\Document;

use Brick\Math\BigDecimal;
use Brick\Money\Money;


final readonly class VatSummaryLine
{
	public function __construct(
		public BigDecimal $vatRate,
		public Money $base,
		public Money $vat,
		/** základ a daň v Kč u dokladu v cizí měně (kurz dokladu, HALF_UP na haléře) */
		public ?Money $baseNative = null,
		public ?Money $vatNative = null,
	) {
	}
}
