<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;


/**
 * „Zůstat přihlášen“: příznaková cookie (30 dní) určí platnost cookie session ještě před jejím startem
 * (Nette posílá cookie session při každém startu – bez příznaku platí do zavření prohlížeče).
 */
final class RememberMe
{
	public const string Cookie = 'fakturace_remember';
	public const string Expiration = '30 days';


	/** setup služby session (config/services.neon) – běží před session->start() */
	public static function apply(Session $session, IRequest $request): void
	{
		if ($request->getCookie(self::Cookie) === '1') {
			$session->setExpiration(self::Expiration);
		}
	}


	public static function remember(IResponse $response, bool $remember): void
	{
		$remember
			? $response->setCookie(self::Cookie, '1', self::Expiration, '/', null, null, true, 'Lax')
			: $response->deleteCookie(self::Cookie, '/');
	}
}
