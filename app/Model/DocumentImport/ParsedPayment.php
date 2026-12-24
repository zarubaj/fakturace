<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/** Platební údaje dokladu (splatnost, účet dodavatele, symboly). */
final readonly class ParsedPayment
{
	public function __construct(
		public ?ParsedPaymentMeans $means = null,
		public ?\DateTimeImmutable $dueDate = null,
		/** číslo účtu včetně předčíslí („19-2000145399“) */
		public ?string $accountNumber = null,
		public ?string $bankCode = null,
		public ?string $iban = null,
		public ?string $bic = null,
		public ?string $variableSymbol = null,
		public ?string $constantSymbol = null,
		public ?string $specificSymbol = null,
	) {
	}
}
