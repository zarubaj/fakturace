<?php

declare(strict_types=1);

namespace App\Model\Shared;

use Doctrine\ORM\Mapping as ORM;


/** Snapshot bankovního spojení dodavatele na dokladu (prefix supplier_). */
#[ORM\Embeddable]
final class BankSnapshot
{
	public function __construct(
		#[ORM\Column(name: 'bank_account_number', type: 'string', length: 20, nullable: true)]
		public readonly ?string $accountNumber = null,
		#[ORM\Column(type: 'string', length: 4, nullable: true, options: ['fixed' => true])]
		public readonly ?string $bankCode = null,
		#[ORM\Column(type: 'string', length: 34, nullable: true)]
		public readonly ?string $iban = null,
		#[ORM\Column(type: 'string', length: 11, nullable: true)]
		public readonly ?string $bic = null,
	) {
	}


	/** @return array<string, string|null> */
	public function toArray(): array
	{
		return [
			'accountNumber' => $this->accountNumber,
			'bankCode' => $this->bankCode,
			'iban' => $this->iban,
			'bic' => $this->bic,
		];
	}
}
