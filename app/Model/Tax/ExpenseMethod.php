<?php

declare(strict_types=1);

namespace App\Model\Tax;


/** Způsob uplatnění výdajů § 7 – v této fázi jen paušál 60 % (připraveno na flat_80, flat_40, flat_30, actual). */
enum ExpenseMethod: string
{
	case Flat60 = 'flat_60';


	/** klíč legislativního parametru paušálu {rate, cap} */
	public function parameterKey(): string
	{
		return match ($this) {
			self::Flat60 => 'flat_expense.trade_60',
		};
	}
}
