<?php

declare(strict_types=1);

namespace App\Infrastructure\Registry;

use App\Application\Registry\VatPayerRegistry;
use App\Application\Registry\VatSubjectDto;
use App\Model\Shared\DomainError;
use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;


/**
 * Registr plátců DPH – SOAP služba Finanční správy rozhraniCRPDPH, operace getStatusNespolehlivySubjektRozsirenyV2
 * (plátce / identifikovaná osoba, nespolehlivost, zveřejněné účty). Pevná adresa (ne zadaná uživatelem), timeout 5 s,
 * odpověď se cachuje na 24 hodin. Mezi 0:00 a 0:10 má služba odstávku (statusCode 2 → vat_registry.unavailable).
 */
final class FinancniSpravaVatPayerRegistry implements VatPayerRegistry
{
	public const string DefaultUrl = 'https://adisrws.mfcr.cz/dpr/axis2/services/rozhraniCRPDPH.rozhraniCRPDPHSOAP';

	private const string SoapNamespace = 'http://adis.mfcr.cz/rozhraniCRPDPH/';

	private readonly Cache $cache;

	private readonly HttpClientInterface $client;


	public function __construct(
		private readonly VatSubjectXmlMapper $mapper,
		Storage $storage,
		private readonly string $url = self::DefaultUrl,
		?HttpClientInterface $client = null,
	) {
		$this->cache = new Cache($storage, 'vat-registry');
		$this->client = $client ?? HttpClient::create(['timeout' => 5, 'max_duration' => 5]);
	}


	public function findByDic(string $dic): VatSubjectDto
	{
		$dic = strtoupper(str_replace(' ', '', $dic));
		if (!preg_match('~^CZ(\d{8,10})$~D', $dic, $m)) {
			return new VatSubjectDto($dic, 'not_found', false, null, null, null, []);
		}
		/** @var string $xml */
		$xml = $this->cache->load($dic, function (&$dependencies) use ($m): string {
			$dependencies[Cache::Expire] = '24 hours';
			return $this->fetch($m[1]);
		});
		return $this->mapper->map($xml, $dic);
	}


	private function fetch(string $digits): string
	{
		$body = '<?xml version="1.0" encoding="utf-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"'
			. ' xmlns:roz="' . self::SoapNamespace . '"><soapenv:Body><roz:StatusNespolehlivySubjektRozsirenyV2Request>'
			. '<roz:dic>' . $digits . '</roz:dic></roz:StatusNespolehlivySubjektRozsirenyV2Request></soapenv:Body></soapenv:Envelope>';
		try {
			$response = $this->client->request('POST', $this->url, [
				'headers' => [
					'Content-Type' => 'text/xml; charset=utf-8',
					'SOAPAction' => '"' . self::SoapNamespace . 'getStatusNespolehlivySubjektRozsirenyV2"',
				],
				'body' => $body,
			]);
			if ($response->getStatusCode() !== 200) {
				throw new DomainError('vat_registry.unavailable');
			}
			$xml = $response->getContent();
		} catch (ExceptionInterface $e) {
			throw new DomainError('vat_registry.unavailable', [], $e);
		}
		$this->mapper->map($xml, 'CZ' . $digits); // neplatná odpověď nebo odstávka se necachuje
		return $xml;
	}
}
