<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;


final readonly class JournalTotalsDto extends Dto
{
	public function __construct(
		public string $incomeTaxable,
		public string $incomeNonTaxable,
		public string $expenseTaxable,
		public string $expenseNonTaxable,
		public string $transfer,
		/** daňové příjmy − daňové výdaje */
		public string $taxableResult,
		/** pohyby bez dokladu a bez kategorie */
		public int $uncategorizedCount,
		public string $uncategorizedAmount,
	) {
	}
}
