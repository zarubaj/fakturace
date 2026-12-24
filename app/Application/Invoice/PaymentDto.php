<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Payment\Payment;


final readonly class PaymentDto extends Dto
{
	public function __construct(
		public int $id,
		public string $paidOn,
		public string $amount,
		public string $currency,
		public string $nativeAmount,
		public ?int $bankAccountId,
		public ?int $paymentMethodId,
		public ?string $paymentMethodLabel,
		public string $note,
		public bool $fromBankTransaction,
		public ?int $bankTransactionId = null,
	) {
	}


	public static function from(Payment $p): self
	{
		return new self(
			$p->getId(), (string) Formats::date($p->getPaidOn()), Formats::amount($p->getAmount()),
			$p->getAmount()->getCurrency()->getCurrencyCode(), Formats::amount($p->getNativeAmount()),
			$p->getBankAccount()?->getId(), $p->getPaymentMethod()?->getId(), $p->getPaymentMethod()?->getLabel(),
			$p->getNote(), $p->getBankTransaction() !== null, $p->getBankTransaction()?->getId(),
		);
	}
}
