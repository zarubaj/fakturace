<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;
use App\Model\Finance\FinanceCategory;


final readonly class CategoryDto extends Dto
{
	public function __construct(
		public int $id,
		public ?string $code,
		public string $name,
		/** „Skupina › Kategorie“ */
		public string $path,
		public bool $isGroup,
		public ?int $parentId,
		public ?string $parentName,
		public string $direction,
		public string $taxTreatment,
		public ?string $color,
		public int $sortOrder,
		public bool $active,
		public bool $isSystem,
		/** jde přiřadit na doklad / pohyb (ne skupina, aktivní) */
		public bool $assignable,
	) {
	}


	public static function from(FinanceCategory $c): self
	{
		return new self(
			$c->getId(), $c->getCode(), $c->getName(), $c->getPath(), $c->isGroup(), $c->getParent()?->getId(),
			$c->getParent()?->getName(), $c->getDirection()->value, $c->getTaxTreatment()->value, $c->getColor(),
			$c->getSortOrder(), $c->isActive(), $c->isSystem(), $c->isAssignable(),
		);
	}
}
