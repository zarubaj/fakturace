<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Money\Money;


/**
 * Řádek rozpisu výpočtu: kód kroku (text a šablona vzorce jsou v translátoru `ui.tax.step.<kód>`,
 * `ui.tax.formula.<kód>`), výsledná částka, operandy vzorce a klíče použitých legislativních parametrů.
 */
final readonly class BreakdownLine
{
	/**
	 * @param array<string, array{value: string, kind: string}> $operands kind: money | rate | count
	 * @param list<string> $parameters
	 */
	public function __construct(
		public string $code,
		public Money $amount,
		public array $operands = [],
		public array $parameters = [],
	) {
	}


	/** @return array{code: string, amount: string, operands: array<string, array{value: string, kind: string}>, parameters: list<string>} */
	public function toArray(): array
	{
		return ['code' => $this->code, 'amount' => (string) $this->amount->getAmount(), 'operands' => $this->operands, 'parameters' => $this->parameters];
	}
}
