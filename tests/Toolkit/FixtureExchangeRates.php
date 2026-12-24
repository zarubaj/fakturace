<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Application\Currency\ExchangeRates;
use App\Model\Shared\DomainError;
use Brick\Math\BigDecimal;


/** Pevné kurzy pro testy a E2E (nezávisí na dostupnosti ČNB): EUR 25,00, USD 23,00; ostatní měny nedostupné. */
final class FixtureExchangeRates implements ExchangeRates
{
	public const array Rates = ['EUR' => '25.000000', 'USD' => '23.000000'];


	public function rate(string $currency, \DateTimeImmutable $date): BigDecimal
	{
		if ($currency === 'CZK') {
			return BigDecimal::one();
		}
		return isset(self::Rates[$currency])
			? BigDecimal::of(self::Rates[$currency])
			: throw new DomainError('exchange_rate.unavailable', ['currency' => $currency, 'date' => $date->format('j. n. Y')]);
	}
}
