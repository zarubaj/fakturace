<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/** Pomocné operace nad částkami v Kč (mezivýpočty na 2 desetinná místa HALF_UP). */
final class Amounts
{
	public static function zero(): Money
	{
		return Money::zero('CZK');
	}


	public static function min(Money $a, Money $b): Money
	{
		return $a->isLessThan($b) ? $a : $b;
	}


	public static function max(Money $a, Money $b): Money
	{
		return $a->isGreaterThan($b) ? $a : $b;
	}


	public static function nonNegative(Money $a): Money
	{
		return self::max($a, self::zero());
	}


	public static function times(Money $a, BigDecimal|int $factor): Money
	{
		return $a->multipliedBy($factor, RoundingMode::HalfUp);
	}


	/** @param list<Money> $amounts */
	public static function sum(array $amounts): Money
	{
		return array_reduce($amounts, static fn(Money $carry, Money $m): Money => $carry->plus($m), self::zero());
	}
}
