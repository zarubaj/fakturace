<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Company\VatRegistration;


final readonly class VatRegistrationDto extends Dto
{
	public function __construct(
		public int $id,
		/** payer | identified */
		public string $status,
		public string $validFrom,
		/** null = trvá */
		public ?string $validTo,
		public string $dic,
		/** month | quarter, u identifikované osoby null */
		public ?string $taxPeriod,
		public string $note,
	) {
	}


	public static function from(VatRegistration $r): self
	{
		return new self(
			$r->getId(), $r->getStatus()->value, (string) Formats::date($r->getValidFrom()), Formats::date($r->getValidTo()),
			$r->getDic(), $r->getTaxPeriod()?->value, $r->getNote(),
		);
	}
}
