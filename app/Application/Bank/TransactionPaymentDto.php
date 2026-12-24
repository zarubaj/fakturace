<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Payment\Payment;


/** Platba vzniklá z transakce (přiřazení k faktuře). */
final readonly class TransactionPaymentDto extends Dto
{
	public function __construct(
		public int $paymentId,
		public int $documentId,
		public ?string $documentNumber,
		public string $customerName,
		public string $amount,
		public string $currency,
		public string $paidOn,
		/** stav úhrady faktury po přiřazení */
		public string $paymentStatus,
		/** issued = vydaná faktura, received = přijatý doklad; customerName je pak dodavatel */
		public string $direction = 'issued',
		/** invoice | proforma (výzva k úhradě) | receipt */
		public string $documentType = 'invoice',
	) {
	}


	public static function from(Payment $p): self
	{
		$d = $p->getDocument();
		return new self(
			$p->getId(), $d->getId(), $d->getNumber(), ($d->isReceived() ? $d->getSupplier() : $d->getCustomer())->name, Formats::amount($p->getAmount()),
			$p->getAmount()->getCurrency()->getCurrencyCode(), (string) Formats::date($p->getPaidOn()), $d->getPaymentStatus()->value,
			$d->getDirection()->value, $d->getType()->value,
		);
	}
}
