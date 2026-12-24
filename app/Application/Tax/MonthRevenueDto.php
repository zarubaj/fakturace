<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;


/** Fakturované výnosy měsíce (vystavené faktury podle data plnění). */
final readonly class MonthRevenueDto extends Dto
{
	public function __construct(
		public int $month,
		/** výnosy v Kč */
		public string $amount,
		/** měsíc spadá do započítaného období (1…m) */
		public bool $counted,
	) {
	}
}
