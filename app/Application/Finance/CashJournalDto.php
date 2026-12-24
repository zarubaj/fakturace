<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Peněžní deník za období: chronologické řádky a součty sloupců (daňová evidence, peněžní princip). */
final readonly class CashJournalDto extends Dto
{
	/** @param list<JournalRowDto> $rows */
	public function __construct(
		public string $from,
		public string $to,
		#[ListOf(JournalRowDto::class)]
		public array $rows,
		public JournalTotalsDto $totals,
	) {
	}
}
