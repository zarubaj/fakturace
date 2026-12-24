<?php

declare(strict_types=1);

namespace App\Presentation\Format;


final class DateFormatter
{
	/** „7. 11. 2026“ z ISO data / času */
	public static function date(?string $iso): string
	{
		if ($iso === null || $iso === '') {
			return '';
		}
		$date = new \DateTimeImmutable($iso);
		return $date->format('j. n. Y');
	}


	public static function dateTime(?string $iso): string
	{
		if ($iso === null || $iso === '') {
			return '';
		}
		return new \DateTimeImmutable($iso)->setTimezone(new \DateTimeZone('Europe/Prague'))->format('j. n. Y H:i');
	}
}
