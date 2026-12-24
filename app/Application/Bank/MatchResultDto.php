<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;


final readonly class MatchResultDto extends Dto
{
	public function __construct(
		/** prověřené nespárované příchozí transakce */
		public int $checkedCount,
		public int $matchedCount,
	) {
	}
}
