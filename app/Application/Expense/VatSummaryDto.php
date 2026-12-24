<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\DocumentVatSummary;


/** Rekapitulace DPH dokladu po sazbách. */
final readonly class VatSummaryDto extends Dto
{
	public function __construct(
		public string $vatRate,
		public string $base,
		public string $vat,
		/** základ a daň v Kč u vydaného dokladu v cizí měně */
		public ?string $baseNative = null,
		public ?string $vatNative = null,
	) {
	}


	public static function from(DocumentVatSummary $s): self
	{
		return new self((string) $s->getVatRate()->strippedOfTrailingZeros(), Formats::amount($s->getBase()), Formats::amount($s->getVat()),
			$s->getBaseNative() === null ? null : Formats::amount($s->getBaseNative()), $s->getVatNative() === null ? null : Formats::amount($s->getVatNative()));
	}
}
