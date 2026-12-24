<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use Doctrine\ORM\Mapping as ORM;


/** Společný základ access tokenu, refresh tokenu a autorizačního kódu (identifikátor = jti / kód). */
#[ORM\MappedSuperclass]
abstract class OAuthToken
{
	#[ORM\Id]
	#[ORM\Column(type: 'string', length: 100)]
	protected string $identifier;

	#[ORM\Column(type: 'datetime_immutable')]
	protected \DateTimeImmutable $expiresAt;

	#[ORM\Column(type: 'boolean')]
	protected bool $revoked = false;

	#[ORM\Column(type: 'datetime_immutable')]
	protected \DateTimeImmutable $createdAt;


	public function getIdentifier(): string
	{
		return $this->identifier;
	}


	public function getExpiresAt(): \DateTimeImmutable
	{
		return $this->expiresAt;
	}


	public function isRevoked(): bool
	{
		return $this->revoked;
	}


	public function revoke(): void
	{
		$this->revoked = true;
	}
}
