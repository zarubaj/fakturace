<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Shared\Dto;
use App\Model\Recurring\RecurringDocumentItem;


final readonly class RecurringItemDto extends Dto
{
	public function __construct(
		public int $position,
		/** text se zástupnými symboly období */
		public string $name,
		public string $quantity,
		public string $unit,
		public string $unitPrice,
		public ?int $categoryId,
		/** sazba DPH („21“), „none“ = mimo DPH, null = základní sazba */
		public ?string $vatRate = null,
	) {
	}


	public static function from(RecurringDocumentItem $i): self
	{
		return new self($i->getPosition(), $i->getName(), (string) $i->getQuantity(), $i->getUnitCode(), (string) $i->getUnitPrice(), $i->getCategory()?->getId(), $i->getVatRate());
	}
}
