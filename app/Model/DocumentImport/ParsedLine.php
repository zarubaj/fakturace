<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;

use Brick\Math\BigDecimal;


/** Položka dokladu ze zdrojového souboru; částky bez DPH v měně dokladu. */
final readonly class ParsedLine
{
	public function __construct(
		public string $name,
		public BigDecimal $quantity,
		public string $unit,
		public BigDecimal $unitPrice,
		public BigDecimal $lineTotal,
		public ?BigDecimal $vatRate,
		public BigDecimal $vatAmount,
	) {
	}
}
