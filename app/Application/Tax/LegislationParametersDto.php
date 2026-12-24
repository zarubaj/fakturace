<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Legislativní parametry a strategie platné v roce pro právní formu (měsíční minima všemi záznamy platnými v roce). */
final readonly class LegislationParametersDto extends Dto
{
	/**
	 * @param list<LegalParameterDto> $parameters
	 * @param list<string> $missing
	 * @param list<string> $strategies
	 */
	public function __construct(
		public int $year,
		/** individual | legal_entity */
		public string $legalForm,
		#[ListOf(LegalParameterDto::class)]
		public array $parameters,
		#[ListOf('string')]
		public array $missing,
		#[ListOf('string')]
		public array $strategies,
	) {
	}
}
