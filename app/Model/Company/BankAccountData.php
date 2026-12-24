<?php

declare(strict_types=1);

namespace App\Model\Company;


final readonly class BankAccountData
{
	public function __construct(
		public string $name,
		public ?string $accountNumber,
		public ?string $bankCode,
		public ?string $iban,
		public ?string $bic,
		public string $currency = 'CZK',
		public bool $isDefault = false,
		public bool $active = true,
		public int $sortOrder = 0,
		public bool $pairingEnabled = false,
		public AccountType $type = AccountType::Bank,
	) {
	}
}
