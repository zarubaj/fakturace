<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Krok výpočtu: kód (text a vzorec v UI z translátoru), částka, operandy vzorce, použité legislativní parametry. */
final readonly class BreakdownLineDto extends Dto
{
	/**
	 * @param array<string, array{value: string, kind: string}> $operands kind: money | rate | count
	 * @param list<string> $parameters
	 */
	public function __construct(
		public string $code,
		public string $amount,
		public array $operands,
		#[ListOf('string')]
		public array $parameters,
	) {
	}


	/** @param array<string, mixed> $a */
	public static function fromArray(array $a): self
	{
		/** @var array<string, array{value: string, kind: string}> $operands */
		$operands = (array) ($a['operands'] ?? []);
		/** @var list<string> $parameters */
		$parameters = array_values((array) ($a['parameters'] ?? []));
		return new self((string) $a['code'], (string) $a['amount'], $operands, $parameters);
	}
}
