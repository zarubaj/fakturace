<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'oauth_access_token')]
#[ORM\Index(columns: ['client_identifier', 'user_id'])]
class OAuthAccessToken extends OAuthToken
{
	#[ORM\Column(type: 'string', length: 255)]
	private string $clientIdentifier;

	#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
	private ?int $userId;

	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $accountId;

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $scopes;


	/** @param list<string> $scopes */
	public function __construct(string $identifier, string $clientIdentifier, ?int $userId, int $accountId, array $scopes, \DateTimeImmutable $expiresAt, \DateTimeImmutable $now)
	{
		$this->identifier = $identifier;
		$this->clientIdentifier = $clientIdentifier;
		$this->userId = $userId;
		$this->accountId = $accountId;
		$this->scopes = $scopes;
		$this->expiresAt = $expiresAt;
		$this->createdAt = $now;
	}
}
