<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use App\Model\Shared\DomainError;


/** Pro klíč a datum neexistuje platný legislativní parametr (nebo výpočetní strategie) – výpočet se neprovede. */
final class MissingLegislation extends DomainError
{
	public function __construct(
		public readonly string $key,
		public readonly \DateTimeImmutable $at,
	) {
		parent::__construct('legislation.missing', ['key' => $key, 'date' => $at->format('Y-m-d'), 'year' => (int) $at->format('Y')]);
	}
}
