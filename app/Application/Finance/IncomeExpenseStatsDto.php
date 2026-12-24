<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Statistika příjmů a výdajů za rok (a měsíc) podle kategorií – peněžní princip, CZK. */
final readonly class IncomeExpenseStatsDto extends Dto
{
	/**
	 * @param list<StatsLineDto> $categories
	 * @param list<MonthStatsDto> $months
	 */
	public function __construct(
		public int $year,
		public ?int $month,
		public JournalTotalsDto $totals,
		#[ListOf(StatsLineDto::class)]
		public array $categories,
		#[ListOf(MonthStatsDto::class)]
		public array $months,
	) {
	}
}
