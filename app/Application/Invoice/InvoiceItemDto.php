<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\DocumentItem;


final readonly class InvoiceItemDto extends Dto
{
	public function __construct(
		public int $position,
		public string $name,
		/** bez koncových nul */
		public string $quantity,
		public string $unit,
		public string $unitPrice,
		public ?string $vatRate,
		public string $lineTotal,
		public ?string $vatAmount,
		public string $lineTotalWithVat,
		/** vlastní kategorie položky; null = kategorie hlavičky */
		public ?int $categoryId = null,
		public ?string $categoryName = null,
	) {
	}


	public static function from(DocumentItem $i): self
	{
		return new self(
			$i->getPosition(), $i->getName(), Formats::quantity($i->getQuantity()), $i->getUnitCode(),
			Formats::amount($i->getUnitPrice()),
			$i->getVatRate() === null ? null : (string) $i->getVatRate(),
			Formats::amount($i->getLineTotal()),
			$i->getVatAmount() === null ? null : Formats::amount($i->getVatAmount()),
			Formats::amount($i->getLineTotalWithVat()),
			$i->getCategory()?->getId(),
			$i->getCategory()?->getPath(),
		);
	}
}
