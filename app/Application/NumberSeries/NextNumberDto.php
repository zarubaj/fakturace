<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Shared\Dto;


final readonly class NextNumberDto extends Dto
{
	public function __construct(
		public string $number,
		public string $variableSymbol,
		public string $periodKey,
	) {
	}
}
