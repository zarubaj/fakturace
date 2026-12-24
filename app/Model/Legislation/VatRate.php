<?php

declare(strict_types=1);

namespace App\Model\Legislation;


/** Sazba DPH platná k datu (záznam legislativy vat.rate.*). */
final readonly class VatRate
{
	public function __construct(
		/** standard | reduced | reduced_first | reduced_second | zero */
		public string $kind,
		/** sazba v procentech jako řetězec bez desetin („21“) */
		public string $rate,
		public \DateTimeImmutable $validFrom,
		public ?\DateTimeImmutable $validTo,
		public string $legalRef,
	) {
	}
}
