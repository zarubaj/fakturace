<?php

declare(strict_types=1);

namespace App\Model\Recurring;


/**
 * Výpočet období pravidelného dokladu: n-té období začíná `starts_on` + n × interval měsíců, den v měsíci
 * se drží podle začátku a u kratšího měsíce se zkrátí na poslední den (31. 1. → 28. 2. → 31. 3.); období končí den
 * před začátkem dalšího. Vystavení: předem `offset` dní před začátkem období, „pozadu“ (za uplynulé období)
 * `offset` dní po jeho konci.
 */
final readonly class RecurringSchedule
{
	public function __construct(
		public \DateTimeImmutable $startsOn,
		public RecurringIntervalUnit $unit,
		public int $count,
		public int $issueOffsetDays = 0,
		public bool $billInArrears = false,
	) {
		if ($count < 1) {
			throw new \InvalidArgumentException('Interval musí být alespoň 1.');
		}
	}


	public function periodStart(int $index): \DateTimeImmutable
	{
		$months = $index * $this->count * $this->unit->months();
		$y = (int) $this->startsOn->format('Y');
		$m = (int) $this->startsOn->format('n') - 1 + $months;
		$year = $y + intdiv($m, 12);
		$month = $m % 12 + 1;
		$day = min((int) $this->startsOn->format('j'), (int) $this->startsOn->setDate($year, $month, 1)->format('t'));
		return $this->startsOn->setDate($year, $month, $day);
	}


	/** @return array{\DateTimeImmutable, \DateTimeImmutable} [od, do] včetně */
	public function period(int $index): array
	{
		return [$this->periodStart($index), $this->periodStart($index + 1)->modify('-1 day')];
	}


	/** den, kdy se doklad za období vystaví */
	public function issueOn(int $index): \DateTimeImmutable
	{
		[$from, $to] = $this->period($index);
		return $this->billInArrears
			? $to->modify('+' . $this->issueOffsetDays . ' days')
			: $from->modify('-' . $this->issueOffsetDays . ' days');
	}
}
