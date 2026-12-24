<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Model\Document\Document;


/** Snapshot dodavatele vč. bankovního spojení v okamžiku vystavení. */
final readonly class SupplierDto extends Dto
{
	public function __construct(
		public PartyDto $party,
		public string $registryText,
		public bool $vatPayer,
		public ?string $phone,
		public ?string $bankAccountNumber,
		public ?string $bankCode,
		public ?string $iban,
		public ?string $bic,
		/** stav vůči DPH k DUZP: none | identified | payer */
		public string $vatStatus = 'none',
	) {
	}


	public static function from(Document $d): self
	{
		$bank = $d->getSupplierBank();
		return new self(
			PartyDto::from($d->getSupplier()), $d->getSupplierRegistryText(), $d->isSupplierVatPayer(), $d->getSupplierPhone(),
			$bank->accountNumber, $bank->bankCode, $bank->iban, $bank->bic, $d->getSupplierVatStatus()->value,
		);
	}
}
