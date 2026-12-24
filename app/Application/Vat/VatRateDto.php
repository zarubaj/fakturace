<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Legislation\VatRate;


final readonly class VatRateDto extends Dto
{
	public function __construct(
		/** standard | reduced | reduced_first | reduced_second | zero */
		public string $kind,
		/** sazba v % („21“) – hodnota vatRate položek */
		public string $rate,
		public string $validFrom,
		/** null = platí dál */
		public ?string $validTo,
		public string $legalRef,
	) {
	}


	public static function from(VatRate $r): self
	{
		return new self($r->kind, $r->rate, (string) Formats::date($r->validFrom), Formats::date($r->validTo), $r->legalRef);
	}
}
