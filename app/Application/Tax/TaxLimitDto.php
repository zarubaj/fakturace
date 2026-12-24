<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Tax\LimitResult;


/** Ukazatel limitu: hodnota, hranice, zbývá, % vyčerpání, stav (ok | near | exceeded; u podmínky reached | below). */
final readonly class TaxLimitDto extends Dto
{
	public function __construct(
		public string $code,
		public string $value,
		public string $limit,
		public string $remaining,
		public string $percent,
		public string $status,
		/** max = horní hranice, min = podmínka, které je třeba dosáhnout */
		public string $direction,
		public ?string $parameter,
	) {
	}


	public static function from(LimitResult $l): self
	{
		return new self($l->code, Formats::amount($l->value), Formats::amount($l->limit), Formats::amount($l->remaining()),
			$l->percent(), $l->status(), $l->direction, $l->parameter);
	}
}
