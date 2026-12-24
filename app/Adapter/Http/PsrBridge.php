<?php

declare(strict_types=1);

namespace App\Adapter\Http;

use Nette\Http\IRequest;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;


/** Nette HTTP požadavek ↔ PSR-7 (league/oauth2-server a mcp/sdk pracují s PSR-7). */
final class PsrBridge
{
	private Psr17Factory $factory;


	public function __construct()
	{
		$this->factory = new Psr17Factory;
	}


	public function factory(): Psr17Factory
	{
		return $this->factory;
	}


	/**
	 * Největší tělo požadavku REST / MCP / OAuth (base64 příloha 10 MB ≈ 13,4 MB JSON). toPsr čte celé tělo do paměti
	 * ještě před ověřením tokenu – obří tělo od anonyma by vyčerpalo paměť i workery. Apache
	 * navíc LimitRequestBody (i pro chunked bez Content-Length).
	 */
	public const int MaxBodyBytes = 32 * 1024 * 1024;


	/** Content-Length nad MaxBodyBytes – adaptér odpoví 413 a tělo nečte */
	public static function bodyTooLarge(IRequest $request): bool
	{
		$length = $request->getHeader('Content-Length');
		return $length !== null && (!ctype_digit(trim($length)) || (int) trim($length) > self::MaxBodyBytes);
	}


	public function toPsr(IRequest $request): ServerRequestInterface
	{
		$psr = $this->factory->createServerRequest($request->getMethod(), (string) $request->getUrl(), $_SERVER);
		foreach ($request->getHeaders() as $name => $value) {
			$psr = $psr->withHeader((string) $name, $value);
		}
		$body = (string) $request->getRawBody();
		$psr = $psr->withBody($this->factory->createStream($body))
			->withQueryParams($request->getQuery())
			->withCookieParams($request->getCookies());
		$post = $request->getPost();
		if ($post === [] && str_contains((string) $request->getHeader('Content-Type'), 'application/x-www-form-urlencoded')) {
			parse_str($body, $post);
		}
		return $psr->withParsedBody($post);
	}


	public function response(): ResponseInterface
	{
		return $this->factory->createResponse();
	}


	/** @param array<mixed> $data */
	public function json(array $data, int $status = 200, string $contentType = 'application/json'): ResponseInterface
	{
		return $this->factory->createResponse($status)
			->withHeader('Content-Type', $contentType)
			->withBody($this->factory->createStream(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)));
	}
}
