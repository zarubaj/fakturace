<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;


final readonly class MonthIncomeDto extends Dto
{
	public function __construct(
		public int $month,
		/** přijaté platby v Kč */
		public string $amount,
		/** main | side | none */
		public string $activity,
		/** měsíc spadá do započítaného období (1…m) */
		public bool $counted,
	) {
	}
}
