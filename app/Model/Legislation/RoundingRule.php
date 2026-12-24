<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/** Zákonné zaokrouhlení (parametr `rounding.*` s platností): {mode: floor | ceil | half_up, step: 1 | 100 …}. */
final readonly class RoundingRule
{
	public function __construct(
		public RoundingMode $mode,
		public int $step,
	) {
	}


	public static function from(LegalValue $value): self
	{
		$mode = match ($value->text('mode')) {
			'floor' => RoundingMode::Floor,
			'ceil' => RoundingMode::Ceiling,
			'half_up' => RoundingMode::HalfUp,
			default => throw new \LogicException("Neznámé zaokrouhlení v {$value->key}"),
		};
		return new self($mode, $value->field('step')->toInt());
	}


	public function apply(Money $money): Money
	{
		$step = BigDecimal::of($this->step);
		$amount = $money->getAmount()->dividedBy($step, 0, $this->mode)->multipliedBy($step);
		return Money::of($amount->toScale(2), $money->getCurrency());
	}
}
