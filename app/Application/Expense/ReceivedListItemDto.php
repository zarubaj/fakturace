<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\Document;


final readonly class ReceivedListItemDto extends Dto
{
	public function __construct(
		public int $id,
		public string $type,
		public string $status,
		public string $paymentStatus,
		public bool $overdue,
		public ?string $number,
		public ?string $supplierNumber,
		public string $supplierName,
		public string $issueDate,
		public ?string $receivedAt,
		public string $dueDate,
		public string $total,
		public string $paidAmount,
		public string $currency,
		public ?string $categoryName,
		/** počet příloh (scan / originál) */
		public int $attachmentCount = 0,
	) {
	}


	public static function from(Document $d, \DateTimeImmutable $today, int $attachmentCount = 0): self
	{
		return new self(
			$d->getId(), $d->getType()->value, $d->getStatus()->value, $d->getPaymentStatus()->value, $d->isOverdue($today),
			$d->getNumber(), $d->getSupplierNumber(), $d->getSupplier()->name, (string) Formats::date($d->getIssueDate()),
			Formats::date($d->getReceivedAt()), (string) Formats::date($d->getDueDate()), Formats::amount($d->getTotal()),
			Formats::amount($d->getPaidAmount()), $d->getCurrency(), $d->getCategory()?->getPath(), $attachmentCount,
		);
	}
}
