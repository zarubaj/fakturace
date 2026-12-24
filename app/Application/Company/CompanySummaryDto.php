<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\Dto;
use App\Model\Company\Company;


final readonly class CompanySummaryDto extends Dto
{
	public function __construct(
		public int $id,
		public string $name,
		public ?string $ico,
	) {
	}


	public static function from(Company $c): self
	{
		return new self($c->getId(), $c->getName(), $c->getIco());
	}
}
