<?php

declare(strict_types=1);

namespace App\Model\Recurring;


/** Jednotka intervalu pravidelného dokladu – jen měsíce a roky (týdny a dny nedávají u předplatného smysl). */
enum RecurringIntervalUnit: string
{
	case Month = 'month';
	case Year = 'year';


	public function months(): int
	{
		return $this === self::Year ? 12 : 1;
	}
}
