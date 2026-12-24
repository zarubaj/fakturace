<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Shared\Rounding;


final readonly class PaymentMethodData
{
	public function __construct(
		public PaymentMethodCode $code,
		public string $label,
		public Rounding $rounding,
		public bool $showBankDetails,
		public bool $showQr,
		public bool $isDefault = false,
		public bool $active = true,
	) {
	}
}
