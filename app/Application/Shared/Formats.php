<?php

declare(strict_types=1);

namespace App\Application\Shared;

use Brick\Math\BigDecimal;
use Brick\Money\Money;


/** Převody pro DTO a vstupy: částky jako řetězce, data ISO 8601, nikdy float. */
final class Formats
{
	public static function amount(Money $money): string
	{
		return (string) $money->getAmount();
	}


	public static function date(?\DateTimeImmutable $date): ?string
	{
		return $date?->format('Y-m-d');
	}


	public static function dateTime(?\DateTimeImmutable $date): ?string
	{
		return $date?->format(\DATE_ATOM);
	}


	/** množství bez koncových nul („1.5“, „2“) */
	public static function quantity(BigDecimal $quantity): string
	{
		$value = (string) $quantity->strippedOfTrailingZeros();
		return str_contains($value, 'E') ? (string) $quantity : $value;
	}


	/** @throws ValidationFailed */
	public static function parseDate(string $value, string $field): \DateTimeImmutable
	{
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Prague'));
		if ($date === false || $date->format('Y-m-d') !== $value) {
			throw ValidationFailed::field($field, 'date');
		}
		return $date;
	}
}
