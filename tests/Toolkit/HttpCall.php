<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Adapter\Api\OAuthPresenter;
use App\Adapter\Api\RestPresenter;
use App\Adapter\Http\PsrResponse;
use App\Adapter\Mcp\ServerPresenter;
use Nette\Application\Request as AppRequest;
use Nette\Application\Responses\CallbackResponse;
use Nette\DI\Container;
use Nette\Http\Request;
use Nette\Http\UrlScript;


/** Volání API presenterů (REST, MCP, OAuth) s vlastním HTTP požadavkem – bez webového serveru. */
final class HttpCall
{
	public function __construct(
		private readonly Container $container,
	) {
	}


	/**
	 * @param array<string, string> $headers
	 * @param array<string, mixed>|null $json
	 * @return array{status: int, headers: array<string, string>, body: string, json: mixed}
	 */
	public function rest(string $method, string $path, ?string $token, ?array $json = null, array $headers = []): array
	{
		$body = $json === null ? '' : (string) json_encode($json);
		$request = $this->request($method, '/api/v1' . $path, $headers + ['Content-Type' => 'application/json'] + ($token ? ['Authorization' => "Bearer $token"] : []), $body);
		$presenter = $this->container->createInstance(RestPresenter::class, ['httpRequest' => $request, 'httpResponse' => $response = new CapturedResponse]);
		\assert($presenter instanceof RestPresenter);
		return $this->send($presenter->run(new AppRequest('Api:Rest', $method, ['path' => ltrim(explode('?', $path)[0], '/')])), $request, $response);
	}


	/**
	 * MCP JSON-RPC zpráva (Streamable HTTP, JSON odpověď).
	 * @param array<string, mixed> $message
	 * @return array{status: int, headers: array<string, string>, body: string, json: mixed}
	 */
	public function mcp(array $message, string $token, ?string $session = null): array
	{
		$headers = [
			'Content-Type' => 'application/json',
			'Accept' => 'application/json, text/event-stream',
			'Authorization' => "Bearer $token",
			'Mcp-Protocol-Version' => '2025-06-18',
		] + ($session ? ['Mcp-Session-Id' => $session] : []);
		$request = $this->request('POST', '/mcp', $headers, (string) json_encode($message));
		$presenter = $this->container->createInstance(ServerPresenter::class, ['httpRequest' => $request, 'sessionDir' => dirname(__DIR__) . '/temp/mcp-sessions']);
		\assert($presenter instanceof ServerPresenter);
		$result = $this->send($presenter->run(new AppRequest('Mcp:Server', 'POST')), $request, new CapturedResponse);
		if (preg_match('~^data: (.+)$~m', $result['body'], $m)) {
			$result['json'] = json_decode($m[1], true);
		}
		return $result;
	}


	/**
	 * @param array<string, string> $form
	 * @param array<string, string> $headers
	 * @return array{status: int, headers: array<string, string>, body: string, json: mixed}
	 */
	public function oauth(string $action, array $form, array $headers = []): array
	{
		$body = http_build_query($form);
		$request = $this->request('POST', '/oauth/' . $action, $headers + ['Content-Type' => 'application/x-www-form-urlencoded'], $body, $form);
		$presenter = $this->container->createInstance(OAuthPresenter::class, ['httpRequest' => $request]);
		\assert($presenter instanceof OAuthPresenter);
		return $this->send($presenter->run(new AppRequest('Api:OAuth', 'POST', ['action' => $action])), $request, new CapturedResponse);
	}


	/**
	 * @param array<string, string> $headers
	 * @param array<string, string> $post
	 */
	public function request(string $method, string $path, array $headers, string $body, array $post = []): Request
	{
		$url = new UrlScript('http://localhost' . $path, '/');
		parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
		$url = $url->withQuery($query);
		return new Request($url, $post, [], [], array_change_key_case($headers, CASE_LOWER), $method, '127.0.0.1', null, static fn() => $body);
	}


	/** @return array{status: int, headers: array<string, string>, body: string, json: mixed} */
	private function send(\Nette\Application\Response $appResponse, Request $request, CapturedResponse $response): array
	{
		if ($appResponse instanceof PsrResponse) {
			$psr = $appResponse->response;
			$psr->getBody()->rewind();
			$body = $psr->getBody()->getContents();
			$headers = array_map(static fn(array $v) => implode(', ', $v), $psr->getHeaders());
			return ['status' => $psr->getStatusCode(), 'headers' => array_change_key_case($headers, CASE_LOWER), 'body' => $body, 'json' => json_decode($body, true)];
		}
		\assert($appResponse instanceof CallbackResponse);
		$captured = $response;
		ob_start();
		$appResponse->send($request, $captured);
		$body = (string) ob_get_clean();
		return ['status' => $captured->status, 'headers' => $captured->headers, 'body' => $body, 'json' => json_decode($body, true)];
	}
}
