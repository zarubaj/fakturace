<?php

declare(strict_types=1);

namespace App\Model\Contact;


final readonly class ContactBankAccountData
{
	public function __construct(
		public ?string $accountNumber,
		public ?string $bankCode,
		public ?string $iban = null,
		public ?string $bic = null,
		public bool $isDefault = false,
		public string $note = '',
	) {
	}
}
