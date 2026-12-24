<?php

declare(strict_types=1);

namespace App\Model\Document;

use Brick\Money\Money;


/** Stav úhrady – odvozený z plateb, přepočítává se při každé změně plateb. Tolerance 0. */
enum PaymentStatus: string
{
	case Unpaid = 'unpaid';
	case PartiallyPaid = 'partially_paid';
	case Paid = 'paid';
	case Overpaid = 'overpaid';


	public static function of(Money $paid, Money $total): self
	{
		if ($total->isNegative()) {
			// opravný daňový doklad: platby jsou vrácení (záporné), stav podle vrácené části
			return self::of($paid->negated(), $total->negated());
		}
		return match (true) {
			$paid->isZero() || $paid->isNegative() => self::Unpaid,
			$paid->isLessThan($total) => self::PartiallyPaid,
			$paid->isEqualTo($total) => self::Paid,
			default => self::Overpaid,
		};
	}


	public function isSettled(): bool
	{
		return $this === self::Paid || $this === self::Overpaid;
	}
}
