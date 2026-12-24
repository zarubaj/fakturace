<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Application\Shared\TenantContext;
use App\Infrastructure\OAuth\League\UserEntity;
use App\Model\Audit\AuditChannel;
use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ServerRequestInterface;


/**
 * Bearer JWT z OAuth → TenantContext (uživatel a účet z `sub`, scopes, klient). Token uživatele platí jen
 * s aktivním souhlasem (odvolání v Můj účet → Přidělená oprávnění). Firmu volí každý požadavek zvlášť.
 */
final class BearerAuthenticator
{
	public function __construct(
		private readonly OAuthServerFactory $factory,
		private readonly OAuthStorage $storage,
		private readonly EntityManagerInterface $em,
		private readonly Clock $clock,
	) {
	}


	/** @throws OAuthServerException */
	public function authenticate(ServerRequestInterface $request, AuditChannel $channel): TenantContext
	{
		$request = $this->factory->resourceServer()->validateAuthenticatedRequest($request);
		$subject = UserEntity::parse((string) $request->getAttribute('oauth_user_id'));
		$clientId = (string) $request->getAttribute('oauth_client_id');
		if ($subject === null) {
			throw OAuthServerException::accessDenied('Token není vázaný na účet.');
		}
		// deaktivovaný klient: už vydané tokeny přestanou platit hned (ne až vypršením)
		if ($this->storage->findClient($clientId)?->isActive() !== true) {
			throw OAuthServerException::accessDenied('Klient je deaktivovaný.');
		}
		/** @var list<string> $scopes */
		$scopes = array_values(array_filter((array) $request->getAttribute('oauth_scopes'), is_string(...)));
		if ($subject['userId'] !== null) {
			$consent = $this->storage->activeConsent($subject['userId'], $subject['accountId'], $clientId);
			if ($consent === null) {
				throw OAuthServerException::accessDenied('Souhlas s přístupem byl odvolán.');
			}
			// naposledy použito – nejvýš jednou za minutu
			$last = $consent->getLastUsedAt();
			$now = $this->clock->now();
			if ($last === null || $now->getTimestamp() - $last->getTimestamp() > 60) {
				$consent->used($now);
				$this->em->flush();
			}
		}
		return new TenantContext($subject['accountId'], $subject['userId'], null, $channel, $clientId, $scopes);
	}
}
