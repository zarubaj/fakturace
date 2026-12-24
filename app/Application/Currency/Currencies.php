<?php

declare(strict_types=1);

namespace App\Application\Currency;


/**
 * Podporované měny dokladů a účtů: CZK + měny z kurzovního lístku ČNB se 2 desetinnými místy
 * (měny bez haléřů jako JPY nebo ISK DECIMAL(15,2) a Brick\Money s výchozím kontextem nepodporují).
 */
final class Currencies
{
	public const string Base = 'CZK';

	public const array Supported = ['CZK', 'EUR', 'USD', 'GBP', 'CHF', 'PLN', 'HUF', 'SEK', 'NOK', 'DKK', 'CAD', 'AUD', 'RON', 'BGN', 'CNY'];
}
