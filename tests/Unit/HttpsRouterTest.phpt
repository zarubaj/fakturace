<?php

/**
 * HttpsRouter (parametr https / APP_HTTPS): HTTP → 308 na https:// se stejnou cestou a query, HTTPS a vypnutý
 * režim projdou do vnitřního routeru, X-Forwarded-Proto: https od nedůvěryhodné proxy nepřesměruje (smyčka);
 * cizí doména mimo AllowedHosts (APP_HOST) → 421, povolené domény i pro MCP ochranu proti DNS rebindingu.
 */

declare(strict_types=1);

use App\Presentation\Router\HttpsRouter;
use Nette\Application\Responses\RedirectResponse;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Routing\Router;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$inner = new class implements Router {
	public function match(Nette\Http\IRequest $httpRequest): ?array
	{
		return ['presenter' => 'Sign', 'action' => 'in'];
	}


	public function constructUrl(array $params, UrlScript $refUrl): ?string
	{
		return 'https://fakturace.test/prihlaseni';
	}
};
$request = static fn(string $url, array $headers = []) => new Request(new UrlScript($url), headers: $headers);

$router = new HttpsRouter($inner);
Assert::same(['presenter' => 'Https'], $router->match($request('http://fakturace.test/oauth/authorize?client_id=x')));
$redirect = static fn(string $url) => new App\Presentation\Https\HttpsPresenter($request($url))
	->run(new Nette\Application\Request('Https'));
$response = $redirect('http://fakturace.test/oauth/authorize?client_id=x&state=1');
Assert::type(RedirectResponse::class, $response);
Assert::same('https://fakturace.test/oauth/authorize?client_id=x&state=1', $response->getUrl());
Assert::same(308, $response->getCode());
Assert::same('https://fakturace.test:8443/mcp', $redirect('http://fakturace.test:8443/mcp')->getUrl());

Assert::same(['presenter' => 'Sign', 'action' => 'in'], $router->match($request('https://fakturace.test/prihlaseni')));
Assert::same(['presenter' => 'Sign', 'action' => 'in'], $router->match($request('http://fakturace.test/', ['X-Forwarded-Proto' => 'https'])));
Assert::same(['presenter' => 'Sign', 'action' => 'in'], new HttpsRouter($inner, false)->match($request('http://app-e2e/')));
Assert::same('https://fakturace.test/prihlaseni', $router->constructUrl([], new UrlScript('https://fakturace.test/')));

// povolené domény (APP_HOST): cizí Host → 421 dřív než přesměrování na HTTPS; localhost vždy (healthcheck)
$hosts = App\Infrastructure\Network\AllowedHosts::fromEnv(' Fakturace.test, api.fakturace.test ');
$guarded = new HttpsRouter($inner, true, $hosts);
Assert::same(['presenter' => 'Https', 'action' => 'misdirected'], $guarded->match($request('https://evil.example/prihlaseni')));
Assert::same(['presenter' => 'Https', 'action' => 'misdirected'], $guarded->match($request('http://evil.example/')));
Assert::same(['presenter' => 'Sign', 'action' => 'in'], $guarded->match($request('https://fakturace.test/prihlaseni')));
Assert::same(['presenter' => 'Sign', 'action' => 'in'], $guarded->match($request('https://api.fakturace.test./prihlaseni')));
Assert::same(['presenter' => 'Sign', 'action' => 'in'], new HttpsRouter($inner, false, $hosts)->match($request('http://localhost/')));
$misdirected = new App\Presentation\Https\HttpsPresenter($request('https://evil.example/'), $httpResponse = new Nette\Http\Response)
	->run(new Nette\Application\Request('Https', params: ['action' => 'misdirected']));
Assert::type(Nette\Application\Responses\TextResponse::class, $misdirected);
Assert::same(421, $httpResponse->getCode());
// MCP (DnsRebindingProtectionMiddleware): povolené domény, bez nastavení jen aktuální host
Assert::same(['fakturace.test', 'api.fakturace.test', 'localhost', '127.0.0.1', '[::1]'], $hosts->forMcp('evil.example'));
Assert::same(['evil.example', 'localhost', '127.0.0.1', '[::1]'], new App\Infrastructure\Network\AllowedHosts()->forMcp('Evil.example'));
Assert::true(new App\Infrastructure\Network\AllowedHosts()->allows('cokoli.example'));

Assert::true(HttpsRouter::requiredFromEnv(false));
Assert::true(HttpsRouter::requiredFromEnv(''));
Assert::true(HttpsRouter::requiredFromEnv('1'));
Assert::false(HttpsRouter::requiredFromEnv('0'));
Assert::false(HttpsRouter::requiredFromEnv('off'));
