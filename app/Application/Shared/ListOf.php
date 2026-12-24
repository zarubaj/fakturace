<?php

declare(strict_types=1);

namespace App\Application\Shared;


/** Typ položek pole v DTO: třída DTO nebo skalár ('string', 'int'). */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class ListOf
{
	public function __construct(
		public readonly string $type,
	) {
	}
}
