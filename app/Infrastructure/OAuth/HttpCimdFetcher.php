<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Infrastructure\Network\OutboundBlocked;
use App\Infrastructure\Network\OutboundGuard;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;


/**
 * Jen HTTPS, timeout 5 s, nejvýše 64 kB, přesměrování jen v rámci stejného hostu (nejvýše 3). Host se před každým
 * požadavkem ověří přes OutboundGuard (žádné privátní sítě mimo konfiguraci) a spojení jde na ověřenou IP.
 */
final class HttpCimdFetcher implements CimdFetcher
{
	private const int MaxBytes = 65536;


	private readonly HttpClientInterface $client;


	/** @param HttpClientInterface|null $client jen pro testy (MockHttpClient); musí nepřesměrovávat sám */
	public function __construct(
		private readonly OutboundGuard $guard,
		?HttpClientInterface $client = null,
	) {
		$this->client = $client ?? HttpClient::create(['timeout' => 5, 'max_duration' => 5, 'max_redirects' => 0]);
	}


	public function fetch(string $url): array
	{
		$client = $this->client;
		$host = parse_url($url, PHP_URL_HOST);
		$current = $url;
		try {
			for ($redirects = 0; $redirects <= 3; $redirects++) {
				if (parse_url($current, PHP_URL_SCHEME) !== 'https' || parse_url($current, PHP_URL_HOST) !== $host) {
					throw new CimdException('Metadata klienta musí být na HTTPS na stejném hostu.');
				}
				$ip = $this->guard->resolve((string) $host);
				$response = $client->request('GET', $current, [
					'headers' => ['Accept' => 'application/json'],
					// spojení na ověřenou IP (TLS a Host dál podle názvu) – bez druhého překladu DNS
					'resolve' => filter_var(trim((string) $host, '[]'), FILTER_VALIDATE_IP) === false ? [(string) $host => $ip] : [],
				]);
				$status = $response->getStatusCode();
				if ($status >= 300 && $status < 400) {
					$location = $response->getHeaders(false)['location'][0] ?? '';
					$current = str_starts_with($location, '/') ? 'https://' . $host . $location : $location;
					continue;
				}
				if ($status !== 200) {
					throw new CimdException("Metadata klienta vrátila HTTP $status.");
				}
				$body = '';
				foreach ($client->stream($response) as $chunk) {
					$body .= $chunk->getContent();
					if (strlen($body) > self::MaxBytes) {
						$response->cancel();
						throw new CimdException('Metadata klienta jsou větší než 64 kB.');
					}
				}
				$data = Json::decode($body, forceArrays: true);
				if (!is_array($data)) {
					throw new CimdException('Metadata klienta nejsou JSON objekt.');
				}
				/** @var array<string, mixed> $data */
				return $data;
			}
		} catch (OutboundBlocked $e) {
			throw new CimdException($e->getMessage(), 0, $e);
		} catch (ExceptionInterface | JsonException $e) {
			throw new CimdException('Metadata klienta nejde stáhnout: ' . $e->getMessage(), 0, $e);
		}
		throw new CimdException('Příliš mnoho přesměrování.');
	}
}
