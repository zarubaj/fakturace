<?php

/** DocumentCalculator: řádky HALF_UP na haléře, 3 desetinná místa množství, zaokrouhlení na celé Kč (±), prázdný doklad. */

declare(strict_types=1);

use App\Model\Document\DocumentCalculator;
use App\Model\Document\ItemData;
use App\Model\Shared\Rounding;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$calc = new DocumentCalculator;
$item = static fn(string $q, string $p) => new ItemData('x', BigDecimal::of($q), 'ks', Money::of($p, 'CZK'));

// [množství, cena] → řádek
foreach ([
	['1', '100.00', '100.00'],
	['10.5', '1200.00', '12600.00'],
	['0.333', '10.00', '3.33'],     // 3.33
	['0.125', '0.04', '0.01'],      // 0.005 → HALF_UP 0.01
	['0.125', '0.03', '0.00'],      // 0.00375 → 0.00
	['1.005', '1.00', '1.01'],      // 1.005 → 1.01
	['2.5', '0.01', '0.03'],        // 0.025 → 0.03
	['3', '-50.00', '-150.00'],
	['1.234', '999.99', '1233.99'], // 1233.98766 → 1233.99
] as [$q, $p, $expected]) {
	$r = $calc->calculate('CZK', [$item($q, $p)], Rounding::None);
	Assert::same($expected, (string) $r->lines[0]->lineTotal->getAmount(), "$q × $p");
	Assert::same($expected, (string) $r->total->getAmount());
}

// součet řádků, bez zaokrouhlení
$r = $calc->calculate('CZK', [$item('1', '199.90'), $item('2', '0.05')], Rounding::None);
Assert::same('200.00', (string) $r->subtotal->getAmount());
Assert::same('0.00', (string) $r->roundingAdjustment->getAmount());
Assert::same('0.00', (string) $r->vatTotal->getAmount());

// zaokrouhlení na celé Kč: kladná a záporná korekce, hrana .50
foreach ([
	['199.40', '199.00', '-0.40'],
	['199.50', '200.00', '0.50'],
	['199.49', '199.00', '-0.49'],
	['199.60', '200.00', '0.40'],
	['200.00', '200.00', '0.00'],
] as [$price, $total, $adjustment]) {
	$r = $calc->calculate('CZK', [$item('1', $price)], Rounding::WholeCurrency);
	Assert::same($total, (string) $r->total->getAmount(), $price);
	Assert::same($adjustment, (string) $r->roundingAdjustment->getAmount(), $price);
	// vlastnost: subtotal + vat + korekce = total
	Assert::true($r->subtotal->plus($r->vatTotal)->plus($r->roundingAdjustment)->isEqualTo($r->total));
}

// prázdný doklad = 0
$r = $calc->calculate('CZK', [], Rounding::WholeCurrency);
Assert::same('0.00', (string) $r->total->getAmount());
Assert::same([], $r->lines);
Assert::same([], $r->vatSummary);

// položka v jiné měně
Assert::exception(fn() => $calc->calculate('CZK', [new ItemData('x', BigDecimal::one(), 'ks', Money::of('1', 'EUR'))], Rounding::None),
	App\Model\Shared\DomainError::class, 'document.item.currency_mismatch');

// doklad s DPH (přijatý): sazba na položce, ceny bez DPH / s DPH, mimo DPH, souhrn po sazbách od nejvyšší
$vatItem = static fn(string $p, ?string $rate) => new ItemData('x', BigDecimal::one(), 'ks', Money::of($p, 'CZK'), null, $rate === null ? null : BigDecimal::of($rate));
$r = $calc->calculate('CZK', [$vatItem('4999.00', '21'), $vatItem('500.00', '12'), $vatItem('89.00', null), $vatItem('100.00', '21')], Rounding::None, withVat: true);
Assert::same('5688.00', (string) $r->subtotal->getAmount());
Assert::same('1130.79', (string) $r->vatTotal->getAmount()); // 1049,79 + 60 + 21
Assert::same('6818.79', (string) $r->total->getAmount());
Assert::same(['21.00:5099.00:1070.79', '12.00:500.00:60.00'], array_map(fn($l) => $l->vatRate->toScale(2) . ':' . $l->base->getAmount() . ':' . $l->vat->getAmount(), $r->vatSummary));
Assert::null($r->lines[2]->vatAmount);
// ceny s DPH: součet s DPH přesně, daň = 121 × 21 / 121
$r = $calc->calculate('CZK', [$vatItem('121.00', '21'), $vatItem('100.00', '0')], Rounding::None, withVat: true, pricesIncludeVat: true);
Assert::same('221.00', (string) $r->total->getAmount());
Assert::same('21.00', (string) $r->vatTotal->getAmount());
Assert::same('200.00', (string) $r->subtotal->getAmount());
// bez withVat se sazba položky ignoruje (neplátce)
Assert::same('121.00', (string) $calc->calculate('CZK', [$vatItem('121.00', '21')], Rounding::None)->total->getAmount());
