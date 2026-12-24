<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;


/** Součet kategorie (nebo skupiny) za období. */
final readonly class StatsLineDto extends Dto
{
	public function __construct(
		public ?int $categoryId,
		public string $name,
		public ?string $groupName,
		/** income | expense */
		public string $direction,
		public string $taxTreatment,
		public ?string $color,
		public string $amount,
		/** podíl na součtu směru v % (1 desetinné místo) */
		public string $share,
	) {
	}
}
