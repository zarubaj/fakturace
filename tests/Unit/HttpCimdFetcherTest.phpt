<?php

/**
 * Stažení metadat OAuth klienta (CIMD, client_id = URL): jen HTTPS, přesměrování jen na stejný host (nejvýše 3),
 * HTTP mimo 200, víc než 64 kB, nevalidní JSON a host v privátní síti (OutboundGuard) = CimdException.
 * HTTP klient je MockHttpClient, host je veřejná IP (bez překladu DNS).
 */

declare(strict_types=1);

use App\Infrastructure\Network\OutboundGuard;
use App\Infrastructure\OAuth\CimdException;
use App\Infrastructure\OAuth\HttpCimdFetcher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$url = 'https://1.1.1.1/oauth/client.json';
$metadata = '{"client_id":"https://1.1.1.1/oauth/client.json","client_name":"Klient","redirect_uris":["https://1.1.1.1/cb"]}';

/** @param list<MockResponse> $responses */
$fetcher = static function (array $responses, ?array &$requested = null): HttpCimdFetcher {
	$requested = [];
	$client = new MockHttpClient(function (string $method, string $url) use (&$responses, &$requested): MockResponse {
		$requested[] = $url;
		return array_shift($responses) ?? new MockResponse('', ['http_code' => 599]);
	});
	return new HttpCimdFetcher(new OutboundGuard, $client);
};
$fails = static fn(HttpCimdFetcher $f, string $message, string $target = 'https://1.1.1.1/oauth/client.json') => Assert::exception(fn() => $f->fetch($target), CimdException::class, $message);

// v pořádku, i po přesměrování na stejném hostu (relativní i absolutní Location)
Assert::same('Klient', $fetcher([new MockResponse($metadata)])->fetch($url)['client_name']);
$data = $fetcher([
	new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /v2/client.json']]),
	new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location: https://1.1.1.1/v3/client.json']]),
	new MockResponse($metadata),
], $requested)->fetch($url);
Assert::same(['https://1.1.1.1/cb'], $data['redirect_uris']);
Assert::same(['https://1.1.1.1/oauth/client.json', 'https://1.1.1.1/v2/client.json', 'https://1.1.1.1/v3/client.json'], $requested);

// jen HTTPS a stejný host, i po přesměrování
$fails($fetcher([new MockResponse($metadata)]), 'Metadata klienta musí být na HTTPS na stejném hostu.', 'http://1.1.1.1/oauth/client.json');
$fails($fetcher([new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: https://8.8.8.8/client.json']])]), 'Metadata klienta musí být na HTTPS na stejném hostu.');
$fails($fetcher([new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: http://1.1.1.1/client.json']])]), 'Metadata klienta musí být na HTTPS na stejném hostu.');
$loop = array_fill(0, 4, new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /znovu']]));
$fails($fetcher($loop), 'Příliš mnoho přesměrování.');

// odpověď: jiný status, velikost, JSON
$fails($fetcher([new MockResponse('nenalezeno', ['http_code' => 404])]), 'Metadata klienta vrátila HTTP 404.');
$fails($fetcher([new MockResponse('{"x":"' . str_repeat('a', 70000) . '"}')]), 'Metadata klienta jsou větší než 64 kB.');
$fails($fetcher([new MockResponse('<html>')]), 'Metadata klienta nejde stáhnout: %a%');
$fails($fetcher([new MockResponse('"řetězec"')]), 'Metadata klienta nejsou JSON objekt.');
$fails($fetcher([new MockResponse('', ['error' => 'timeout'])]), 'Metadata klienta nejde stáhnout: %a%');

// privátní a vyhrazené sítě (SSRF) se nestahují vůbec
$blocked = $fetcher([new MockResponse($metadata)], $requested);
$fails($blocked, '%a%vede do privátní nebo vyhrazené sítě%a%', 'https://127.0.0.1/client.json');
$fails($blocked, '%a%vede do privátní nebo vyhrazené sítě%a%', 'https://[::1]/client.json');
$fails($blocked, '%a%vede do privátní nebo vyhrazené sítě%a%', 'https://169.254.169.254/latest/meta-data');
Assert::same([], $requested);
