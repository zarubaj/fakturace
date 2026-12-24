<?php

/**
 * Kurzy ČNB (denni_kurz.txt): parsování lístku (kurz za množství → za 1 jednotku), dotaz s datem DD.MM.YYYY,
 * cache lístku (minulé dny natrvalo – druhý dotaz nejde na síť), CZK bez dotazu, neznámá měna a výpadek služby
 * = exchange_rate.unavailable. Lístek je vymyšlený ve tvaru skutečného.
 */

declare(strict_types=1);

use App\Infrastructure\ExchangeRate\CnbExchangeRates;
use App\Infrastructure\FixedClock;
use App\Model\Shared\DomainError;
use Nette\Caching\Storages\MemoryStorage;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$sheet = "27.02.2026 #41\nzemě|měna|množství|kód|kurz\nEMU|euro|1|EUR|24,315\nJaponsko|jen|100|JPY|15,912\nUSA|dolar|1|USD|22,870\nPoškozený|řádek|x|ABC|1,0\n";

$parsed = CnbExchangeRates::parse($sheet);
Assert::same(['EUR' => '24.315000', 'JPY' => '0.159120', 'USD' => '22.870000'], $parsed);
Assert::same([], CnbExchangeRates::parse('nic'));

$requests = [];
$client = new MockHttpClient(function (string $method, string $url) use (&$requests, $sheet): MockResponse {
	$requests[] = $method . ' ' . $url;
	return new MockResponse($sheet);
});
$rates = new CnbExchangeRates(new MemoryStorage, new FixedClock('2026-03-01 12:00:00'), 'https://cnb.example/denni_kurz.txt', $client);

Assert::same('1', (string) $rates->rate('CZK', new DateTimeImmutable('2026-02-27')));
Assert::same([], $requests);
Assert::same('24.315000', (string) $rates->rate('EUR', new DateTimeImmutable('2026-02-27')));
Assert::same('0.159120', (string) $rates->rate('JPY', new DateTimeImmutable('2026-02-27')));
Assert::same(['GET https://cnb.example/denni_kurz.txt?date=27.02.2026'], $requests); // druhá měna z cache

$e = Assert::exception(fn() => $rates->rate('XYZ', new DateTimeImmutable('2026-02-27')), DomainError::class);
Assert::same(['exchange_rate.unavailable', 'XYZ'], [$e->errorCode, $e->params['currency']]);

// výpadek služby (HTTP 500) i síťová chyba = nedostupné, nic se necachuje
$failing = new CnbExchangeRates(new MemoryStorage, new FixedClock, 'https://cnb.example/denni_kurz.txt', new MockHttpClient([
	new MockResponse('chyba', ['http_code' => 500]),
	new MockResponse('', ['error' => 'timeout']),
	new MockResponse($sheet),
]));
foreach ([1, 2] as $attempt) {
	$e = Assert::exception(fn() => $failing->rate('EUR', new DateTimeImmutable('2026-02-27')), DomainError::class);
	Assert::same('exchange_rate.unavailable', $e->errorCode);
}
Assert::same('22.870000', (string) $failing->rate('USD', new DateTimeImmutable('2026-02-27')));
