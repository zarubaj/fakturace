<?php

declare(strict_types=1);

namespace App\Model\Account;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Passkey (WebAuthn credential) uživatele. Záznam credentialu (veřejný klíč, čítač, transporty) je JSON,
 * kterému rozumí jen implementace Application\Account\PasskeyCeremony; doména drží identifikátor a název.
 */
#[ORM\Entity]
#[ORM\Table(name: 'user_passkey')]
class Passkey implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private User $user;

	/** ID credentialu v base64url */
	#[ORM\Column(type: 'string', length: 255, unique: true)]
	private string $credentialId;

	#[ORM\Column(type: 'text')]
	private string $record;

	#[ORM\Column(type: 'string', length: 100)]
	private string $name;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lastUsedAt = null;


	public function __construct(User $user, string $credentialId, string $record, string $name)
	{
		$this->user = $user;
		$this->credentialId = $credentialId;
		$this->record = $record;
		$this->name = $name;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getUser(): User
	{
		return $this->user;
	}


	public function getCredentialId(): string
	{
		return $this->credentialId;
	}


	public function getRecord(): string
	{
		return $this->record;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getLastUsedAt(): ?\DateTimeImmutable
	{
		return $this->lastUsedAt;
	}


	/** po přihlášení: nový stav credentialu (čítač podpisů, příznaky zálohy) */
	public function used(string $record, \DateTimeImmutable $at): void
	{
		$this->record = $record;
		$this->lastUsedAt = $at;
	}
}
