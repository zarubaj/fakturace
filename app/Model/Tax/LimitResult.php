<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Ukazatel limitu: sledovaná hodnota, hranice, zbývající částka a stav. Horní limit (direction max): ok < 80 %,
 * near ≥ 80 %, exceeded nad hranicí. Podmínka (direction min, např. příjem pro daňový bonus): reached / below.
 */
final readonly class LimitResult
{
	public const string Ok = 'ok';
	public const string Near = 'near';
	public const string Exceeded = 'exceeded';
	public const string Reached = 'reached';
	public const string Below = 'below';


	public function __construct(
		public string $code,
		public Money $value,
		public Money $limit,
		public string $direction = 'max',
		/** parametr, ze kterého hranice pochází */
		public ?string $parameter = null,
	) {
	}


	public function remaining(): Money
	{
		return Amounts::nonNegative($this->limit->minus($this->value));
	}


	/** vyčerpání v % (1 desetinné místo) */
	public function percent(): string
	{
		if ($this->limit->isZero()) {
			return $this->value->isPositive() ? '100.0' : '0.0';
		}
		return (string) $this->value->getAmount()->multipliedBy(100)->dividedBy($this->limit->getAmount(), 1, RoundingMode::HalfUp);
	}


	public function status(): string
	{
		if ($this->direction === 'min') {
			return $this->value->isGreaterThanOrEqualTo($this->limit) ? self::Reached : self::Below;
		}
		if ($this->value->isGreaterThan($this->limit)) {
			return self::Exceeded;
		}
		return $this->value->multipliedBy(5)->isGreaterThanOrEqualTo($this->limit->multipliedBy(4)) ? self::Near : self::Ok;
	}
}
