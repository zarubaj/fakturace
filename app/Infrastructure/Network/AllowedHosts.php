<?php

declare(strict_types=1);

namespace App\Infrastructure\Network;


/**
 * Domény, na kterých aplikace běží (parametr allowedHosts, v Dockeru APP_HOST, víc čárkami). Absolutní adresy
 * (issuer OAuth, OpenAPI, relying party passkey) se skládají z hlavičky Host – cizí Host (host header injection,
 * DNS rebinding na MCP) se proto odmítne už v routeru (421). Prázdný seznam = kontrola vypnutá (vývoj).
 * localhost a loopback projdou vždy (healthcheck v kontejneru).
 */
final readonly class AllowedHosts
{
	private const array Local = ['localhost', '127.0.0.1', '[::1]', '::1'];

	/** @var list<string> */
	public array $hosts;


	/** @param list<string>|string|null $hosts seznam nebo řetězec oddělený čárkami */
	public function __construct(array|string|null $hosts = [])
	{
		$list = is_array($hosts) ? $hosts : explode(',', (string) $hosts);
		$this->hosts = array_values(array_unique(array_filter(array_map(static fn($h): string => strtolower(trim((string) $h)), $list), static fn(string $h): bool => $h !== '')));
	}


	public static function fromEnv(string|false $value): self
	{
		return new self($value === false ? '' : $value);
	}


	public function enabled(): bool
	{
		return $this->hosts !== [];
	}


	/** @param string $host jen jméno bez portu (UrlScript::getHost) */
	public function allows(string $host): bool
	{
		$host = strtolower(rtrim($host, '.'));
		return !$this->enabled() || in_array($host, $this->hosts, true) || in_array($host, self::Local, true);
	}


	/**
	 * pro MCP DnsRebindingProtectionMiddleware: povolené domény + loopback; vypnuto = jen aktuální host
	 * @return list<string>
	 */
	public function forMcp(string $currentHost): array
	{
		return array_values(array_unique([...($this->enabled() ? $this->hosts : [strtolower($currentHost)]), 'localhost', '127.0.0.1', '[::1]']));
	}
}
