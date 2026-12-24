<?php

declare(strict_types=1);

namespace App\Model\Finance;


final readonly class FinanceCategoryData
{
	public function __construct(
		public string $name,
		public CategoryDirection $direction,
		public TaxTreatment $taxTreatment,
		public bool $isGroup = false,
		public ?FinanceCategory $parent = null,
		public ?string $color = null,
		public int $sortOrder = 0,
		public bool $active = true,
	) {
	}
}
