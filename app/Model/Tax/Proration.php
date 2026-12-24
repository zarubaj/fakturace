<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Math\RoundingMode;
use Brick\Money\Money;


/** Poměrné rozpočítání ročních hodnot na m měsíců probíhajícího roku (× m/12, HALF_UP na celé Kč). */
final readonly class Proration
{
	public function __construct(
		public int $months,
	) {
		if ($months < 1 || $months > 12) {
			throw new \InvalidArgumentException('Počet měsíců musí být 1–12.');
		}
	}


	public function isFull(): bool
	{
		return $this->months === 12;
	}


	public function apply(Money $annual): Money
	{
		if ($this->isFull()) {
			return $annual;
		}
		$amount = $annual->getAmount()->multipliedBy($this->months)->dividedBy(12, 0, RoundingMode::HalfUp);
		return Money::of($amount->toScale(2), $annual->getCurrency());
	}
}
