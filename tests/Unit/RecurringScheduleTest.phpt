<?php

/**
 * Období pravidelného dokladu: konce měsíců (31. 1. → 28. 2. → 31. 3.), přestupný rok, čtvrtletí, rok,
 * vystavení předem / pozadu; zástupné symboly období a neznámé symboly.
 */

declare(strict_types=1);

use App\Model\Recurring\PeriodPlaceholders;
use App\Model\Recurring\RecurringIntervalUnit;
use App\Model\Recurring\RecurringSchedule;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$d = static fn(string $s) => new DateTimeImmutable($s);
$fmt = static fn(array $p) => [$p[0]->format('Y-m-d'), $p[1]->format('Y-m-d')];

// měsíčně od 31. 1.: den se drží, u kratšího měsíce poslední den
$monthly = new RecurringSchedule($d('2026-01-31'), RecurringIntervalUnit::Month, 1);
Assert::same(['2026-01-31', '2026-02-27'], $fmt($monthly->period(0)));
Assert::same(['2026-02-28', '2026-03-30'], $fmt($monthly->period(1)));
Assert::same(['2026-03-31', '2026-04-29'], $fmt($monthly->period(2)));
Assert::same('2026-12-31', $monthly->periodStart(11)->format('Y-m-d'));
Assert::same('2028-02-29', $monthly->periodStart(25)->format('Y-m-d')); // přestupný rok

// běžný začátek měsíce, čtvrtletně a ročně
$quarterly = new RecurringSchedule($d('2026-01-01'), RecurringIntervalUnit::Month, 3);
Assert::same(['2026-04-01', '2026-06-30'], $fmt($quarterly->period(1)));
Assert::same(['2026-10-01', '2026-12-31'], $fmt($quarterly->period(3)));
$yearly = new RecurringSchedule($d('2024-02-29'), RecurringIntervalUnit::Year, 1);
Assert::same(['2025-02-28', '2026-02-27'], $fmt($yearly->period(1)));
Assert::same('2028-02-29', $yearly->periodStart(4)->format('Y-m-d'));

// vystavení předem (5 dní před začátkem) a pozadu (3 dny po konci)
$advance = new RecurringSchedule($d('2026-04-01'), RecurringIntervalUnit::Month, 1, issueOffsetDays: 5);
Assert::same('2026-03-27', $advance->issueOn(0)->format('Y-m-d'));
$arrears = new RecurringSchedule($d('2026-04-01'), RecurringIntervalUnit::Month, 1, issueOffsetDays: 3, billInArrears: true);
Assert::same('2026-05-03', $arrears->issueOn(0)->format('Y-m-d'));
Assert::exception(static fn() => new RecurringSchedule($d('2026-01-01'), RecurringIntervalUnit::Month, 0), InvalidArgumentException::class);

// zástupné symboly období
Assert::same(
	'Předplatné duben 2026 (1. 4. 2026 – 30. 4. 2026), Q2, měsíc 4, příště květen; {neznamy} beze změny',
	PeriodPlaceholders::render('Předplatné {mesic} {rok} ({obdobi}), {ctvrtleti}, měsíc {mesic_cislo}, příště {dalsi_mesic}; {neznamy} beze změny', $d('2026-04-01'), $d('2026-04-30')),
);
Assert::same('prosinec → leden', PeriodPlaceholders::render('{mesic} → {dalsi_mesic}', $d('2026-12-01'), $d('2026-12-31')));
Assert::same(['neznamy'], PeriodPlaceholders::unknown('{mesic} {neznamy} {od}'));
Assert::same([], PeriodPlaceholders::unknown('Bez symbolů, jen {od}–{do}'));
