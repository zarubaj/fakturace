<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Shared\Dto;
use App\Model\Contact\ContactBankAccount;


final readonly class ContactBankAccountDto extends Dto
{
	public function __construct(
		public int $id,
		public ?string $accountNumber,
		public ?string $bankCode,
		public ?string $iban,
		public ?string $bic,
		public bool $isDefault,
		public string $note,
		/** „670100-2212345678/6210“ nebo IBAN */
		public string $formatted,
	) {
	}


	public static function from(ContactBankAccount $a): self
	{
		return new self($a->getId(), $a->getAccountNumber(), $a->getBankCode(), $a->getIban(), $a->getBic(), $a->isDefault(), $a->getNote(), $a->formatted());
	}
}
