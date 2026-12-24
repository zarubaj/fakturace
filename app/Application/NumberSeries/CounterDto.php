<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Shared\Dto;


final readonly class CounterDto extends Dto
{
	public function __construct(
		public string $periodKey,
		public int $lastNumber,
	) {
	}
}
