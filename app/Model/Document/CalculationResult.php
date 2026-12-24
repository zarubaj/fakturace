<?php

declare(strict_types=1);

namespace App\Model\Document;

use Brick\Money\Money;


final readonly class CalculationResult
{
	/**
	 * @param list<LineCalculation> $lines ve stejném pořadí jako vstupní položky
	 * @param list<VatSummaryLine> $vatSummary
	 */
	public function __construct(
		public array $lines,
		public Money $subtotal,
		public Money $vatTotal,
		public Money $roundingAdjustment,
		public Money $total,
		public array $vatSummary,
		/** daň v Kč u dokladu v cizí měně (součet souhrnu), jinak null */
		public ?Money $vatTotalNative = null,
	) {
	}
}
