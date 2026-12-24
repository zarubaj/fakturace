<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\Document;


/** Opravný daňový doklad k faktuře (seznam oprav v detailu faktury). */
final readonly class CorrectionRefDto extends Dto
{
	public function __construct(
		public int $id,
		/** null = koncept */
		public ?string $number,
		public string $status,
		public string $issueDate,
		/** záporná částka */
		public string $total,
		public string $reason,
	) {
	}


	public static function from(Document $d): self
	{
		return new self($d->getId(), $d->getNumber(), $d->getStatus()->value, (string) Formats::date($d->getIssueDate()), Formats::amount($d->getTotal()), (string) $d->getCorrectionReason());
	}
}
