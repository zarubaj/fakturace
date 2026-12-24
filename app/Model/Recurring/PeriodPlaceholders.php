<?php

declare(strict_types=1);

namespace App\Model\Recurring;


/**
 * Zástupné symboly období v textech šablony pravidelného dokladu: dosadí se při vystavení a výsledný text
 * se uloží do dokladu (PDF i hash čtou hotový text). Počítají se z fakturovaného období, ne z data vystavení.
 */
final class PeriodPlaceholders
{
	public const array Names = ['obdobi', 'od', 'do', 'mesic', 'mesic_cislo', 'ctvrtleti', 'rok', 'dalsi_mesic'];

	private const array Months = [1 => 'leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];

	private const string Pattern = '~\{([a-z_]+)\}~';


	public static function render(string $text, \DateTimeImmutable $from, \DateTimeImmutable $to): string
	{
		$next = $from->modify('first day of next month');
		$values = [
			'obdobi' => self::date($from) . ' – ' . self::date($to),
			'od' => self::date($from),
			'do' => self::date($to),
			'mesic' => self::Months[(int) $from->format('n')],
			'mesic_cislo' => $from->format('n'),
			'ctvrtleti' => 'Q' . (intdiv((int) $from->format('n') - 1, 3) + 1),
			'rok' => $from->format('Y'),
			'dalsi_mesic' => self::Months[(int) $next->format('n')],
		];
		return (string) preg_replace_callback(self::Pattern, static fn(array $m): string => $values[$m[1]] ?? $m[0], $text);
	}


	/** @return list<string> neznámé symboly v textu (validace šablony) */
	public static function unknown(string $text): array
	{
		preg_match_all(self::Pattern, $text, $m);
		return array_values(array_unique(array_diff($m[1], self::Names)));
	}


	private static function date(\DateTimeImmutable $d): string
	{
		return $d->format('j. n. Y');
	}
}
