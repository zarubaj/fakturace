<?php

declare(strict_types=1);

namespace App\Model\Finance;


/** Směr kategorie: příjem, výdaj, nebo obojí (DPH, převod mezi účty). */
enum CategoryDirection: string
{
	case Income = 'income';
	case Expense = 'expense';
	case Both = 'both';


	/** kategorie je použitelná pro daný směr pohybu / dokladu */
	public function allows(self $direction): bool
	{
		return $this === self::Both || $direction === self::Both || $this === $direction;
	}
}
