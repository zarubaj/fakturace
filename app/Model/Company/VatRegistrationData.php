<?php

declare(strict_types=1);

namespace App\Model\Company;


/** Vstup intervalu registrace k DPH (SaveVatRegistration). */
final readonly class VatRegistrationData
{
	public function __construct(
		/** jen Payer nebo Identified (None = mezera mezi intervaly) */
		public VatStatus $status,
		public \DateTimeImmutable $validFrom,
		public ?\DateTimeImmutable $validTo,
		public string $dic,
		/** povinné u plátce, u identifikované osoby null */
		public ?TaxPeriod $taxPeriod,
		public string $note = '',
	) {
	}
}
