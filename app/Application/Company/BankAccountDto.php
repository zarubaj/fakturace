<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\Dto;
use App\Model\Company\BankAccount;


final readonly class BankAccountDto extends Dto
{
	public function __construct(
		public int $id,
		public string $name,
		public string $currency,
		public ?string $accountNumber,
		public ?string $bankCode,
		public ?string $iban,
		public ?string $bic,
		public bool $isDefault,
		public bool $active,
		public int $sortOrder,
		public bool $pairingEnabled,
		/** bank = bankovní účet, cash = pokladna */
		public string $type = 'bank',
	) {
	}


	public static function from(BankAccount $b): self
	{
		return new self(
			$b->getId(), $b->getName(), $b->getCurrency(), $b->getAccountNumber(), $b->getBankCode(),
			$b->getIban(), $b->getBic(), $b->isDefault(), $b->isActive(), $b->getSortOrder(), $b->isPairingEnabled(), $b->getType()->value,
		);
	}


	/** „19-2000145399/0800“; pokladna prázdné */
	public function formatted(): string
	{
		return $this->accountNumber === null ? '' : $this->accountNumber . '/' . $this->bankCode;
	}
}
