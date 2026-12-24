<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;


final readonly class DocumentNumber
{
	public function __construct(
		public string $number,
		public string $variableSymbol,
		public int $seriesId,
		public string $periodKey,
		public int $sequence,
	) {
	}
}
