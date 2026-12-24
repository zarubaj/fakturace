<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\Document;


/** Faktura, proti které jde započíst opravný doklad (stejný odběratel a měna, nedoplatek). */
final readonly class OffsetCandidateDto extends Dto
{
	public function __construct(
		public int $id,
		public ?string $number,
		public string $issueDate,
		public string $remainingAmount,
		public string $currency,
		/** opravovaná faktura */
		public bool $original,
	) {
	}


	public static function from(Document $d, bool $original): self
	{
		return new self($d->getId(), $d->getNumber(), (string) Formats::date($d->getIssueDate()), Formats::amount($d->remainingAmount()), $d->getCurrency(), $original);
	}
}
