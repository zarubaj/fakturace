<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;


/** Chybějící legislativní parametr (nebo výpočetní strategie) – výpočet se neprovedl. */
final readonly class MissingParameterDto extends Dto
{
	public function __construct(
		public string $key,
		public string $date,
	) {
	}
}
