<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\Dto;
use App\Model\Company\PaymentMethod;


final readonly class PaymentMethodDto extends Dto
{
	public function __construct(
		public int $id,
		public string $code,
		public string $label,
		public string $rounding,
		public bool $showBankDetails,
		public bool $showQr,
		public bool $isDefault,
		public bool $active,
	) {
	}


	public static function from(PaymentMethod $m): self
	{
		return new self(
			$m->getId(), $m->getCode()->value, $m->getLabel(), $m->getRounding()->value,
			$m->showsBankDetails(), $m->showsQr(), $m->isDefault(), $m->isActive(),
		);
	}
}
