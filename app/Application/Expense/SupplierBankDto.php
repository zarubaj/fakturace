<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\Dto;
use App\Model\Shared\BankSnapshot;


/** Účet dodavatele pro úhradu přijatého dokladu. */
final readonly class SupplierBankDto extends Dto
{
	public function __construct(
		public ?string $accountNumber,
		public ?string $bankCode,
		public ?string $iban,
		public ?string $bic,
	) {
	}


	public static function from(BankSnapshot $b): self
	{
		return new self($b->accountNumber, $b->bankCode, $b->iban, $b->bic);
	}


	/** „670100-2212345678/6210“, jinak IBAN, jinak prázdné */
	public function formatted(): string
	{
		return $this->accountNumber !== null ? $this->accountNumber . '/' . $this->bankCode : (string) $this->iban;
	}
}
