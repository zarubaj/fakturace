<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use Nette\Http\IResponse;


/** HTTP odpověď, která jen zaznamená kód a hlavičky (testy API presenterů). */
final class CapturedResponse implements IResponse
{
	public int $status = 200;

	/** @var array<string, string> */
	public array $headers = [];


	public function setCode(int $code, ?string $reason = null): static
	{
		$this->status = $code;
		return $this;
	}


	public function getCode(): int
	{
		return $this->status;
	}


	public function setHeader(string $name, string $value): static
	{
		$this->headers[strtolower($name)] = $value;
		return $this;
	}


	public function addHeader(string $name, string $value): static
	{
		return $this->setHeader($name, $value);
	}


	public function setContentType(string $type, ?string $charset = null): static
	{
		return $this->setHeader('content-type', $type);
	}


	public function redirect(string $url, int $code = self::S302_Found): void
	{
		$this->setCode($code)->setHeader('location', $url);
	}


	public function setExpiration(?string $expire): static
	{
		return $this;
	}


	public function isSent(): bool
	{
		return false;
	}


	public function getHeader(string $header): ?string
	{
		return $this->headers[strtolower($header)] ?? null;
	}


	public function getHeaders(): array
	{
		return $this->headers;
	}


	public function setCookie(string $name, string $value, mixed $expire, ?string $path = null, ?string $domain = null, ?bool $secure = null, ?bool $httpOnly = null): static
	{
		return $this;
	}


	public function deleteCookie(string $name, ?string $path = null, ?string $domain = null, ?bool $secure = null): void
	{
	}
}
