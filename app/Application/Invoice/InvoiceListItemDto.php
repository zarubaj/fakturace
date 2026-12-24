<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\Document;


final readonly class InvoiceListItemDto extends Dto
{
	public function __construct(
		public int $id,
		/** invoice | proforma */
		public string $type,
		public string $status,
		public string $paymentStatus,
		public bool $overdue,
		/** null = koncept */
		public ?string $number,
		public string $customerName,
		public string $issueDate,
		public string $dueDate,
		public string $total,
		public string $paidAmount,
		public string $currency,
		/** null = neodesláno */
		public ?string $sentAt,
		public bool $locked,
		/** výzva vyřízená fakturou */
		public bool $settled = false,
	) {
	}


	public static function from(Document $d, \DateTimeImmutable $today): self
	{
		return new self(
			$d->getId(), $d->getType()->value, $d->getStatus()->value, $d->getPaymentStatus()->value, $d->isOverdue($today), $d->getNumber(),
			$d->getCustomer()->name, (string) Formats::date($d->getIssueDate()), (string) Formats::date($d->getDueDate()),
			Formats::amount($d->getTotal()), Formats::amount($d->getPaidAmount()), $d->getCurrency(),
			Formats::dateTime($d->getSentAt()), $d->isLocked(), $d->isSettled(),
		);
	}
}
