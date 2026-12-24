<?php

/**
 * Registr plátců DPH (SOAP rozhraniCRPDPH, getStatusNespolehlivySubjektRozsirenyV2): mapování odpovědi (plátce,
 * identifikovaná osoba, nespolehlivý plátce, nenalezeno, ukončené účty se vynechají), odstávka a chyba = nedostupné,
 * cache. Fixtura 00006947 je skutečná odpověď služby (Ministerstvo financí), ostatní vymyšlené ve stejném tvaru.
 */

declare(strict_types=1);

use App\Infrastructure\Registry\FinancniSpravaVatPayerRegistry;
use App\Infrastructure\Registry\VatSubjectXmlMapper;
use App\Model\Shared\DomainError;
use Nette\Caching\Storages\MemoryStorage;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$mapper = new VatSubjectXmlMapper;
$fixture = static fn(string $digits): string => (string) file_get_contents(__DIR__ . "/../Fixtures/vat-registry/$digits.xml");

$mf = $mapper->map($fixture('00006947'), 'CZ00006947');
Assert::same(['CZ00006947', 'payer', false, null, '451', 'MINISTERSTVO FINANCÍ'], [$mf->dic, $mf->type, $mf->unreliable, $mf->unreliableSince, $mf->taxOffice, $mf->name]);
Assert::same(['3328001/0710', '19-3328001/0710', '27-3328001/0710'], $mf->bankAccounts);
Assert::true($mf->isPayer());

$payer = $mapper->map($fixture('12345679'), 'CZ12345679');
Assert::same(['2000145399/0800', 'SK3112000000198742637541'], $payer->bankAccounts); // ukončené zveřejnění vynechané

$unreliable = $mapper->map($fixture('99999990'), 'CZ99999990');
Assert::same([true, '2025-06-10', []], [$unreliable->unreliable, $unreliable->unreliableSince, $unreliable->bankAccounts]);

$io = $mapper->map($fixture('8001011234'), 'CZ8001011234');
Assert::same(['identified', false], [$io->type, $io->isPayer()]);

$notFound = $mapper->map('<?xml version="1.0" encoding="utf-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><StatusNespolehlivySubjektRozsirenyResponse xmlns="http://adis.mfcr.cz/rozhraniCRPDPH/"><status odpovedGenerovana="2026-11-08" statusCode="0" statusText="OK"/><statusSubjektu typSubjektu="NENALEZEN" dic="99999999" nespolehlivyPlatce="NENALEZEN"/></StatusNespolehlivySubjektRozsirenyResponse></soapenv:Body></soapenv:Envelope>', 'CZ99999999');
Assert::same(['not_found', false], [$notFound->type, $notFound->isFound()]);

// odstávka (statusCode 2) a nesmyslná odpověď = nedostupné
$outage = '<?xml version="1.0"?><Envelope><Body><R><status odpovedGenerovana="2026-11-08" statusCode="2" statusText="Technologická odstávka"/></R></Body></Envelope>';
Assert::exception(static fn() => $mapper->map($outage, 'CZ12345679'), DomainError::class, 'vat_registry.unavailable');
Assert::exception(static fn() => $mapper->map('<html>', 'CZ12345679'), DomainError::class, 'vat_registry.unavailable');

// HTTP klient: SOAP požadavek s číslicemi DIČ, cache 24 h (druhý dotaz bez požadavku), chyba HTTP = nedostupné
$requests = [];
$client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests, $fixture): MockResponse {
	$requests[] = [$method, $options['body'] ?? ''];
	return new MockResponse($fixture('12345679'));
});
$registry = new FinancniSpravaVatPayerRegistry($mapper, new MemoryStorage, 'https://registr.example/soap', $client);
Assert::same('payer', $registry->findByDic('CZ12345679')->type);
Assert::same('payer', $registry->findByDic('cz 12345679')->type);
Assert::count(1, $requests);
Assert::same('POST', $requests[0][0]);
Assert::contains('<roz:dic>12345679</roz:dic>', $requests[0][1]);
Assert::same('not_found', $registry->findByDic('SK1234567890')->type); // jen tuzemské DIČ

$failing = new FinancniSpravaVatPayerRegistry($mapper, new MemoryStorage, 'https://registr.example/soap', new MockHttpClient(new MockResponse('', ['http_code' => 500])));
Assert::exception(static fn() => $failing->findByDic('CZ12345679'), DomainError::class, 'vat_registry.unavailable');
