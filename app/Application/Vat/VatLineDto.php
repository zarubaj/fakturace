<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;


/** Řádek přehledu DPH po sazbě: základ a daň v Kč. */
final readonly class VatLineDto extends Dto
{
	public function __construct(
		/** sazba v % („21“) */
		public string $rate,
		public string $base,
		public string $vat,
	) {
	}
}
