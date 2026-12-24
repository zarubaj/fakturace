<?php

declare(strict_types=1);

namespace App\Application\Currency;

use App\Model\Shared\DomainError;
use Brick\Math\BigDecimal;


/** Kurzy ČNB: kolik CZK stojí 1 jednotka měny k datu (kurz platný v daný den, o víkendu z posledního pracovního dne). */
interface ExchangeRates
{
	/** @throws DomainError exchange_rate.unavailable – kurz nejde načíst (výpadek, neznámá měna) */
	public function rate(string $currency, \DateTimeImmutable $date): BigDecimal;
}
