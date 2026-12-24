<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Finance\FinanceCategory;
use Brick\Math\BigDecimal;
use Brick\Money\Money;


/** Vstup položky dokladu (už zvalidovaný a naparsovaný z řetězců – nikdy float). */
final readonly class ItemData
{
	public function __construct(
		public string $name,
		public BigDecimal $quantity,
		public string $unitCode,
		public Money $unitPrice,
		/** kategorie položky; null = platí kategorie hlavičky */
		public ?FinanceCategory $category = null,
		/** sazba DPH v % (21, 12, 0); null = mimo DPH / neplátce. Počítá se jen u dokladu s režimem with_vat. */
		public ?BigDecimal $vatRate = null,
		/** vydaný doklad: sazba nezadaná – u plátce základní sazba platná k DUZP */
		public bool $defaultVatRate = false,
	) {
	}
}
