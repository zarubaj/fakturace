<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Math\BigDecimal;
use Brick\Money\Money;


/** Sběr řádků rozpisu během výpočtu (každý krok = řádek) a seznam poměrně rozpočítaných hodnot. */
final class Breakdown
{
	/** @var list<BreakdownLine> */
	private array $lines = [];

	/** @var list<string> */
	private array $prorated = [];


	/**
	 * @param array<string, Money|BigDecimal|int> $operands Money = částka, BigDecimal = sazba, int = počet
	 * @param list<string> $parameters
	 */
	public function add(string $code, Money $amount, array $operands = [], array $parameters = []): Money
	{
		$this->lines[] = new BreakdownLine($code, $amount, array_map(static fn(Money|BigDecimal|int $v): array => match (true) {
			$v instanceof Money => ['value' => (string) $v->getAmount(), 'kind' => 'money'],
			$v instanceof BigDecimal => ['value' => (string) $v, 'kind' => 'rate'],
			default => ['value' => (string) $v, 'kind' => 'count'],
		}, $operands), $parameters);
		return $amount;
	}


	public function prorated(string $code): void
	{
		if (!in_array($code, $this->prorated, true)) {
			$this->prorated[] = $code;
		}
	}


	/** @return list<BreakdownLine> */
	public function lines(): array
	{
		return $this->lines;
	}


	/** @return list<string> */
	public function proratedCodes(): array
	{
		return $this->prorated;
	}
}
