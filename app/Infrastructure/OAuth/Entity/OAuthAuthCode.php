<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'oauth_auth_code')]
class OAuthAuthCode extends OAuthToken
{
	#[ORM\Column(type: 'string', length: 255)]
	private string $clientIdentifier;

	#[ORM\Column(type: 'string', length: 50)]
	private string $userIdentifier;


	public function __construct(string $identifier, string $clientIdentifier, string $userIdentifier, \DateTimeImmutable $expiresAt, \DateTimeImmutable $now)
	{
		$this->identifier = $identifier;
		$this->clientIdentifier = $clientIdentifier;
		$this->userIdentifier = $userIdentifier;
		$this->expiresAt = $expiresAt;
		$this->createdAt = $now;
	}
}
