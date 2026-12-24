<?php

declare(strict_types=1);

namespace App\Presentation\Router;

use App\Infrastructure\Network\AllowedHosts;
use Nette\Http\IRequest;
use Nette\Http\UrlScript;
use Nette\Routing\Router;
use Tracy\Debugger;
use Tracy\ILogger;


/**
 * Parametr `https` (výchozí true, v Dockeru APP_HTTPS): požadavek, který nepřišel přes HTTPS, se přesměruje
 * na https:// (Https\HttpsPresenter, 308 – zachová metodu i tělo, platí i pro API, MCP a OAuth).
 * Za reverzní proxy rozhoduje X-Forwarded-Proto jen z TRUSTED_PROXIES (http.proxy); pokud proxy hlásí HTTPS,
 * ale není důvěryhodná, nepřesměruje se (jinak nekonečná smyčka) a do logu se zapíše varování: aplikace pak
 * nevidí skutečné HTTPS ani IP klienta (session cookie bez Secure, limit pokusů společný pro všechny) – oprava je
 * nastavit TRUSTED_PROXIES.
 * Vypnout jde pro E2E po HTTP a testy (config/e2e.neon, config/test.neon).
 * Před tím odmítne požadavek na cizí doménu (AllowedHosts, APP_HOST) – HttpsPresenter odpoví 421.
 */
final class HttpsRouter implements Router
{
	public function __construct(
		private readonly Router $inner,
		private readonly bool $required = true,
		private readonly AllowedHosts $hosts = new AllowedHosts,
	) {
	}


	/** hodnota proměnné prostředí: nenastavená / prázdná / nečitelná = zapnuto */
	public static function requiredFromEnv(string|false $value): bool
	{
		if ($value === false || trim($value) === '') {
			return true;
		}
		return filter_var(trim($value), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
	}


	private static bool $warned = false;


	/** @return array<string, mixed>|null */
	public function match(IRequest $httpRequest): ?array
	{
		if (!$this->hosts->allows($httpRequest->getUrl()->getHost())) {
			return ['presenter' => 'Https', 'action' => 'misdirected'];
		}
		if ($this->required && !$httpRequest->isSecured()) {
			if (strtolower((string) $httpRequest->getHeader('X-Forwarded-Proto')) !== 'https') {
				return ['presenter' => 'Https'];
			}
			if (!self::$warned && Debugger::$logDirectory !== null) {
				self::$warned = true;
				Debugger::log(sprintf('X-Forwarded-Proto: https z nedůvěryhodné adresy %s – nastavte TRUSTED_PROXIES (jinak cookie bez Secure a limit pokusů na IP proxy).', $httpRequest->getRemoteAddress() ?? '?'), ILogger::WARNING);
			}
		}
		return $this->inner->match($httpRequest);
	}


	/** @param array<string, mixed> $params */
	public function constructUrl(array $params, UrlScript $refUrl): ?string
	{
		return $this->inner->constructUrl($params, $refUrl);
	}
}
