<?php

declare(strict_types=1);

namespace App\Model\Account;

use Doctrine\ORM\Mapping as ORM;


/** Záložní kód dvoufázového ověření (jednorázový); ukládá se jen otisk (HMAC), kód vidí uživatel jednou. */
#[ORM\Entity]
#[ORM\Table(name: 'user_recovery_code')]
class RecoveryCode
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private User $user;

	#[ORM\Column(type: 'string', length: 64)]
	private string $codeHash;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $usedAt = null;


	public function __construct(User $user, string $codeHash)
	{
		$this->user = $user;
		$this->codeHash = $codeHash;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getUser(): User
	{
		return $this->user;
	}


	public function getCodeHash(): string
	{
		return $this->codeHash;
	}


	public function isUsed(): bool
	{
		return $this->usedAt !== null;
	}


	/** @throws \App\Model\Shared\DomainError auth.totp_invalid – kód už byl použitý */
	public function use(\DateTimeImmutable $at): void
	{
		if ($this->usedAt !== null) {
			throw new \App\Model\Shared\DomainError('auth.totp_invalid');
		}
		$this->usedAt = $at;
	}
}
