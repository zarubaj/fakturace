<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;


final readonly class MonthStatsDto extends Dto
{
	public function __construct(
		public int $month,
		/** příjmy bez průběžných položek */
		public string $income,
		/** výdaje bez průběžných položek */
		public string $expense,
		public string $taxableIncome,
		public string $taxableExpense,
	) {
	}
}
