<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use Doctrine\ORM\Mapping as ORM;


/** Udělený souhlas uživatele aplikaci v účtu; odvolání zneplatní její tokeny pro tohoto uživatele. */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_consent')]
#[ORM\Index(columns: ['user_id', 'account_id', 'client_identifier'])]
class OAuthConsent
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lastUsedAt = null;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $revokedAt = null;


	/** @param list<string> $scopes */
	public function __construct(
		#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
		private int $userId,
		#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
		private int $accountId,
		#[ORM\Column(type: 'string', length: 255)]
		private string $clientIdentifier,
		#[ORM\Column(type: 'json')]
		private array $scopes,
		#[ORM\Column(type: 'datetime_immutable')]
		private \DateTimeImmutable $grantedAt,
	) {
	}


	/** @param list<string> $scopes */
	public function regrant(array $scopes, \DateTimeImmutable $now): void
	{
		$this->scopes = array_values(array_unique([...$this->scopes, ...$scopes]));
		$this->grantedAt = $now;
		$this->revokedAt = null;
	}


	public function used(\DateTimeImmutable $now): void
	{
		$this->lastUsedAt = $now;
	}


	public function revoke(\DateTimeImmutable $now): void
	{
		$this->revokedAt = $now;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getUserId(): int
	{
		return $this->userId;
	}


	public function getAccountId(): int
	{
		return $this->accountId;
	}


	public function getClientIdentifier(): string
	{
		return $this->clientIdentifier;
	}


	/** @return list<string> */
	public function getScopes(): array
	{
		return $this->scopes;
	}


	public function getGrantedAt(): \DateTimeImmutable
	{
		return $this->grantedAt;
	}


	public function getLastUsedAt(): ?\DateTimeImmutable
	{
		return $this->lastUsedAt;
	}


	public function getRevokedAt(): ?\DateTimeImmutable
	{
		return $this->revokedAt;
	}


	public function isActive(): bool
	{
		return $this->revokedAt === null;
	}
}
