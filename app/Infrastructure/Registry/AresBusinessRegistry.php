<?php

declare(strict_types=1);

namespace App\Infrastructure\Registry;

use App\Application\Registry\BusinessRegistry;
use App\Application\Registry\RegistrySubjectDto;
use App\Model\Shared\DomainError;
use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;


/**
 * ARES – REST API Ministerstva financí (https://ares.gov.cz/swagger-ui/), endpoint ekonomicke-subjekty/{ico}.
 * Timeout 5 s, odpověď se cachuje na 24 hodin (nalezený i nenalezený subjekt).
 */
final class AresBusinessRegistry implements BusinessRegistry
{
	public const string DefaultUrl = 'https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/';

	private readonly Cache $cache;

	private readonly HttpClientInterface $client;


	public function __construct(
		private readonly AresSubjectMapper $mapper,
		Storage $storage,
		private readonly string $url = self::DefaultUrl,
		?HttpClientInterface $client = null,
	) {
		$this->cache = new Cache($storage, 'ares');
		$this->client = $client ?? HttpClient::create(['timeout' => 5, 'max_duration' => 5]);
	}


	public function findByIco(string $ico): ?RegistrySubjectDto
	{
		/** @var array<mixed>|false $data false = nenalezeno */
		$data = $this->cache->load($ico, function (&$dependencies) use ($ico): array|false {
			$dependencies[Cache::Expire] = '24 hours';
			return $this->fetch($ico);
		});
		return $data === false ? null : $this->mapper->map($data);
	}


	/** @return array<mixed>|false */
	private function fetch(string $ico): array|false
	{
		try {
			$response = $this->client->request('GET', $this->url . rawurlencode($ico), [
				'headers' => ['Accept' => 'application/json'],
			]);
			$status = $response->getStatusCode();
			if ($status === 404) {
				return false;
			}
			if ($status !== 200) {
				throw new DomainError('registry.unavailable');
			}
			$data = Json::decode($response->getContent(), forceArrays: true);
		} catch (ExceptionInterface | JsonException $e) {
			throw new DomainError('registry.unavailable', [], $e);
		}
		if (!is_array($data) || ($data['ico'] ?? null) !== $ico) {
			throw new DomainError('registry.unavailable');
		}
		return $data;
	}
}
