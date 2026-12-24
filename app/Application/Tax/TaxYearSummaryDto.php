<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;


final readonly class TaxYearSummaryDto extends Dto
{
	public function __construct(
		public int $year,
		public bool $closed,
		public bool $hasProfile,
	) {
	}
}
