<?php

/**
 * NumberAllocator: reset na přelomu roku, zpětné datování do minulého roku, ruční přepis a navázání,
 * navázání na předchozí systém, přeskočení obsazeného čísla.
 */

declare(strict_types=1);

use App\Model\NumberSeries\NumberAllocator;
use App\Model\Shared\DomainError;
use App\Tests\Unit\Helpers;
use App\Tests\Unit\InMemoryCounterStore;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/InMemoryCounterStore.php';
require __DIR__ . '/Helpers.php';

$store = new InMemoryCounterStore;
$allocator = new NumberAllocator($store);
$series = Helpers::series();
$take = static function (string $date, ?string $manual = null) use ($allocator, $series, $store): string {
	$n = $allocator->allocate($series, new DateTimeImmutable($date), $manual);
	$store->numbers[1][] = $n->number;
	return $n->number;
};

Assert::same('2611000001', $take('2026-01-05'));
Assert::same('2611000002', $take('2026-06-30'));
// přelom roku: nová řada od 1
Assert::same('2711000001', $take('2027-01-02'));
// zpětné datování do minulého roku pokračuje v řadě 2026
Assert::same('2611000003', $take('2026-12-31'));
Assert::same(['2026' => 3, '2027' => 1], $store->counters[1]);

// ruční přepis: musí odpovídat formátu a období data, další číslo navazuje
Assert::same('2611000050', $take('2026-12-31', '2611000050'));
Assert::same('2611000051', $take('2026-12-31'));
Assert::exception(fn() => $take('2026-12-31', '2611000050'), DomainError::class, 'number_series.manual.taken');
Assert::exception(fn() => $take('2026-12-31', '2511000099'), DomainError::class, 'number_series.manual.format_mismatch');
Assert::exception(fn() => $take('2026-12-31', 'ABC'), DomainError::class, 'number_series.manual.format_mismatch');
// ruční číslo nižší než čítač čítač nesníží
Assert::same('2611000040', $take('2026-12-31', '2611000040'));
Assert::same('2611000052', $take('2026-12-31'));

// obsazené číslo (ručně vložené dřív) se přeskočí
$store->numbers[1][] = '2711000002';
Assert::same('2711000003', $take('2027-03-01'));

// náhled nic nerezervuje
Assert::same('2711000004', $allocator->preview($series, new DateTimeImmutable('2027-03-01')));
Assert::same('2711000004', $allocator->preview($series, new DateTimeImmutable('2027-03-01')));

// navázání na předchozí systém: jen v období bez přidělených čísel
$allocator->setLastNumber($series, '2028', 37);
Assert::same('2811000038', $take('2028-01-10'));
Assert::exception(fn() => $allocator->setLastNumber($series, '2028', 100), DomainError::class, 'number_series.last_number.already_used');
Assert::exception(fn() => $allocator->setLastNumber($series, '28', 1), DomainError::class, 'number_series.period_invalid');

// neaktivní řada
$series->setActive(false);
Assert::exception(fn() => $take('2026-01-01'), DomainError::class, 'number_series.inactive');
