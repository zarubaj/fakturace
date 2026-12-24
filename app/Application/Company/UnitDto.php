<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\Dto;
use App\Model\Company\Unit;


final readonly class UnitDto extends Dto
{
	public function __construct(
		public int $id,
		public string $code,
		public string $label,
		public int $sortOrder,
		public bool $active,
	) {
	}


	public static function from(Unit $u): self
	{
		return new self($u->getId(), $u->getCode(), $u->getLabel(), $u->getSortOrder(), $u->isActive());
	}
}
