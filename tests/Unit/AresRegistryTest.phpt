<?php

/**
 * ARES: mapování odpovědi API na pole firmy / kontaktu (adresa s č. p. / č. o., Praha s obvodem, obec bez ulic,
 * PSČ, právní forma, DIČ, plátce DPH, zápis v OR ze spisové značky), HTTP klient (404 = nenalezeno, chyba = nedostupné,
 * cache) a kontrolní číslice IČO. Fixtury jsou vymyšlené ve skutečném tvaru API.
 */

declare(strict_types=1);

use App\Application\Registry\RegistryInputs;
use App\Infrastructure\Registry\AresBusinessRegistry;
use App\Infrastructure\Registry\AresSubjectMapper;
use App\Model\Shared\DomainError;
use Nette\Caching\Storages\MemoryStorage;
use Nette\Localization\Translator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$root = dirname(__DIR__, 2);
$configurator = App\Bootstrap::boot();
$configurator->setDebugMode(false);
$configurator->setTempDirectory($root . '/tests/temp/ares-unit');
$mapper = new AresSubjectMapper($configurator->createContainer()->getByType(Translator::class));
$fixture = static fn(string $ico): string => (string) file_get_contents(__DIR__ . "/../Fixtures/ares/$ico.json");

// právnická osoba v Praze, zapsaná v OR, plátce DPH
$company = $mapper->map(json_decode($fixture('12345679'), true));
Assert::same('12345679', $company->ico);
Assert::same('Ukázka Rejstříku s.r.o.', $company->name);
Assert::same('legal_entity', $company->legalForm);
Assert::same('CZ12345679', $company->dic);
Assert::same('Evropská 370/15a', $company->street);
Assert::same('Praha 6', $company->city);
Assert::same('160 00', $company->zip);
Assert::same('CZ', $company->country);
Assert::same('Zapsáno v obchodním rejstříku vedeném Městským soudem v Praze, oddíl C, vložka 12345.', $company->registryText);
Assert::true($company->vatRegistered);
Assert::true($company->active);

// fyzická osoba, obec bez ulic, PSČ s nulou na začátku, bez DIČ a zápisu v OR
$person = $mapper->map(json_decode($fixture('87654326'), true));
Assert::same('individual', $person->legalForm);
Assert::same('Jana Ukázková', $person->name);
Assert::same('Lhotka 12', $person->street);
Assert::same('Dolní Lhota', $person->city);
Assert::same('074 01', $person->zip);
Assert::null($person->dic);
Assert::null($person->registryText);
Assert::false($person->vatRegistered);

// zaniklý subjekt, číslo evidenční, zahraniční adresa jen textem
$other = $mapper->map(['ico' => '00000019', 'obchodniJmeno' => 'Zaniklá a.s.', 'pravniForma' => '121', 'datumZaniku' => '2020-01-01',
	'sidlo' => ['kodStatu' => 'SK', 'textovaAdresa' => 'Hlavná 1, 811 01 Bratislava']]);
Assert::false($other->active);
Assert::same('SK', $other->country);
Assert::same('Hlavná 1, 811 01 Bratislava', $other->street);
Assert::same('Chata 7', $mapper->map(['ico' => '1', 'obchodniJmeno' => 'x', 'sidlo' => ['nazevCastiObce' => 'Chata', 'cisloDomovni' => 7]])->street);
Assert::same('Les č. ev. 3', $mapper->map(['ico' => '1', 'obchodniJmeno' => 'x', 'sidlo' => ['nazevUlice' => 'Les', 'cisloDomovni' => 3, 'typCisloDomovni' => 2]])->street);

// HTTP: 200 → subjekt, 404 → null (cachuje se, druhý dotaz nejde na server), 5xx → registry.unavailable
$requests = [];
$client = new MockHttpClient(static function (string $method, string $url) use (&$requests, $fixture): MockResponse {
	$requests[] = $url;
	return match (true) {
		str_ends_with($url, '/12345679') => new MockResponse($fixture('12345679'), ['http_code' => 200]),
		str_ends_with($url, '/11111119') => new MockResponse('', ['http_code' => 503]),
		default => new MockResponse('{"kod":"NENALEZENO"}', ['http_code' => 404]),
	};
});
$registry = new AresBusinessRegistry($mapper, new MemoryStorage, AresBusinessRegistry::DefaultUrl, $client);
Assert::same('Ukázka Rejstříku s.r.o.', $registry->findByIco('12345679')?->name);
Assert::same(AresBusinessRegistry::DefaultUrl . '12345679', $requests[0]);
Assert::null($registry->findByIco('87654326'));
Assert::null($registry->findByIco('87654326'));
Assert::null($registry->findByIco('87654326'));
Assert::same('Ukázka Rejstříku s.r.o.', $registry->findByIco('12345679')?->name);
Assert::count(2, $requests);
Assert::exception(fn() => $registry->findByIco('11111119'), DomainError::class, 'registry.unavailable');

// kontrolní číslice IČO
Assert::true(RegistryInputs::isValidIco('12345679'));
Assert::true(RegistryInputs::isValidIco('27074358'));
Assert::true(RegistryInputs::isValidIco('00006947'));
Assert::false(RegistryInputs::isValidIco('12345678'));
Assert::false(RegistryInputs::isValidIco('1234567'));
