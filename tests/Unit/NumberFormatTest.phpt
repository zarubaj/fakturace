<?php

/** NumberFormat: parsování, validace, generování, VS (max. 10 číslic), kolize vzorů. */

declare(strict_types=1);

use App\Model\NumberSeries\InvalidNumberFormat;
use App\Model\NumberSeries\NumberFormat;
use App\Model\NumberSeries\ResetPeriod;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$d = new DateTimeImmutable('2026-03-15');

// výchozí řada FV
$f = new NumberFormat('{YY}11{NNNNNN}');
Assert::same('2611000001', $f->format(1, $d));
Assert::same('2611000037', $f->format(37, $d));
Assert::same('2511000001', $f->format(1, new DateTimeImmutable('2025-12-31')));
Assert::same(['sequence' => 50, 'year' => 2026, 'month' => null], $f->parse('2611000050'));
Assert::null($f->parse('261100005'));
Assert::null($f->parse('2611000000'));
Assert::true($f->matchesDate('2611000050', $d));
Assert::false($f->matchesDate('2511000050', $d));
Assert::same('2611000050', NumberFormat::variableSymbolOf('2611000050'));
$f->assertSupports(ResetPeriod::Year);
Assert::exception(fn() => $f->assertSupports(ResetPeriod::Month), InvalidNumberFormat::class, 'number_series.format.month_required');

// prefix a oddělovače, měsíční řada
$m = new NumberFormat('FV-{YYYY}/{MM}-{NNN}');
Assert::same('FV-2026/03-007', $m->format(7, $d));
Assert::same('202603007', NumberFormat::variableSymbolOf('FV-2026/03-007'));
Assert::same(['sequence' => 7, 'year' => 2026, 'month' => 3], $m->parse('FV-2026/03-007'));
$m->assertSupports(ResetPeriod::Month);
Assert::same('^FV\-2026/03\-[0-9]{3}$', $m->periodSqlRegex($d, ResetPeriod::Month));

// přetečení pořadí
Assert::exception(fn() => (new NumberFormat('{YY}{NN}'))->format(100, $d), InvalidNumberFormat::class, 'number_series.sequence_overflow');

// validace formátu
foreach ([
	'' => 'number_series.format.empty',
	'{YY}' => 'number_series.format.sequence_count',
	'{NNN}{NNN}' => 'number_series.format.sequence_count',
	'{YY}{N}' => 'number_series.format.sequence_length',
	'{YY}{NNNNNNNNN}' => 'number_series.format.sequence_length',
	'{YYYY}11{NNNNNN}' => 'number_series.format.vs_too_long',    // 12 číslic → VS delší než 10 odmítnut
	'{YY}{XX}{NNN}' => 'number_series.format.unknown_placeholder',
	'{YY}{NNN}}' => 'number_series.format.unknown_placeholder',
] as $format => $code) {
	Assert::exception(fn() => new NumberFormat($format), InvalidNumberFormat::class, $code);
}
Assert::exception(fn() => (new NumberFormat('{NNNN}'))->assertSupports(ResetPeriod::Year), InvalidNumberFormat::class, 'number_series.format.year_required');

// kolize: stejný vzor po nahrazení placeholderů
Assert::true((new NumberFormat('{YY}11{NNNNNN}'))->collidesWith(new NumberFormat('{YY}11{NNNNNN}')));
Assert::false((new NumberFormat('{YY}11{NNNNNN}'))->collidesWith(new NumberFormat('{YY}12{NNNNNN}')));
Assert::true((new NumberFormat('{YY}{MM}{NNNN}'))->collidesWith(new NumberFormat('{YY}{YY}{NNNN}')));
