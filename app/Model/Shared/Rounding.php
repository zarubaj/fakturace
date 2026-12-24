<?php

declare(strict_types=1);

namespace App\Model\Shared;


/** Zaokrouhlení celkové částky dokladu – vlastnost způsobu úhrady, při vystavení zkopírovaná na doklad. */
enum Rounding: string
{
	case None = 'none';
	case WholeCurrency = 'whole_currency';
}
