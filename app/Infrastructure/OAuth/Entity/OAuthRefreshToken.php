<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'oauth_refresh_token')]
#[ORM\Index(columns: ['access_token_identifier'])]
class OAuthRefreshToken extends OAuthToken
{
	#[ORM\Column(type: 'string', length: 100)]
	private string $accessTokenIdentifier;


	public function __construct(string $identifier, string $accessTokenIdentifier, \DateTimeImmutable $expiresAt, \DateTimeImmutable $now)
	{
		$this->identifier = $identifier;
		$this->accessTokenIdentifier = $accessTokenIdentifier;
		$this->expiresAt = $expiresAt;
		$this->createdAt = $now;
	}
}
