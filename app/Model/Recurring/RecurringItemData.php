<?php

declare(strict_types=1);

namespace App\Model\Recurring;

use App\Model\Finance\FinanceCategory;
use Brick\Math\BigDecimal;


/** Položka šablony pravidelného dokladu; název smí obsahovat zástupné symboly období ({mesic}, {obdobi}…). */
final readonly class RecurringItemData
{
	public function __construct(
		public string $name,
		public BigDecimal $quantity,
		public string $unitCode,
		/** cena za jednotku v měně šablony */
		public BigDecimal $unitPrice,
		public ?FinanceCategory $category = null,
		/** sazba DPH („21“), „none“ = mimo DPH, null = základní sazba; použije se jen, je-li firma k DUZP plátcem */
		public ?string $vatRate = null,
	) {
	}
}
