<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;


/** Řádek podkladu souhrnného hlášení: poskytnutí služby (kód plnění 3) odběrateli v jiném členském státě. */
final readonly class EuSalesLineDto extends Dto
{
	public function __construct(
		public string $dic,
		public string $name,
		/** kód plnění souhrnného hlášení */
		public string $code,
		/** hodnota plnění v Kč */
		public string $value,
	) {
	}
}
