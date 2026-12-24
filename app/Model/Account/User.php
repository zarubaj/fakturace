<?php

declare(strict_types=1);

namespace App\Model\Account;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'user')]
class User implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\Column(type: 'string', length: 255, unique: true)]
	private string $email;

	#[ORM\Column(type: 'string', length: 255)]
	private string $passwordHash;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lastLoginAt = null;

	/** zvyšuje se při „odhlásit všude“ a změně hesla – starší session se zneplatní */
	#[ORM\Column(type: 'integer', options: ['unsigned' => true, 'default' => 0])]
	private int $sessionVersion = 0;

	/** sdílený klíč TOTP, zašifrovaný (Application\Account\Totp) – null = dvoufázové ověření vypnuté */
	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $totpSecret = null;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $totpEnabledAt = null;

	/** časový krok (30 s) naposledy použitého kódu – stejný ani starší kód nejde použít znovu */
	#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
	private ?int $totpLastStep = null;

	/** náhodný identifikátor uživatele pro passkey (WebAuthn user.id), bez osobních údajů */
	#[ORM\Column(type: 'string', length: 64, nullable: true, unique: true)]
	private ?string $passkeyHandle = null;


	public function __construct(string $email, string $name, string $passwordHash)
	{
		$this->email = self::normalizeEmail($email);
		$this->name = $name;
		$this->passwordHash = $passwordHash;
	}


	public static function normalizeEmail(string $email): string
	{
		return mb_strtolower(trim($email));
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getEmail(): string
	{
		return $this->email;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getPasswordHash(): string
	{
		return $this->passwordHash;
	}


	public function getLastLoginAt(): ?\DateTimeImmutable
	{
		return $this->lastLoginAt;
	}


	public function getSessionVersion(): int
	{
		return $this->sessionVersion;
	}


	public function changePassword(string $passwordHash): void
	{
		$this->passwordHash = $passwordHash;
		$this->sessionVersion++;
	}


	/** přehashování při změně algoritmu (bez odhlášení) */
	public function rehashPassword(string $passwordHash): void
	{
		$this->passwordHash = $passwordHash;
	}


	public function rename(string $name): void
	{
		$this->name = $name;
	}


	public function loggedIn(\DateTimeImmutable $at): void
	{
		$this->lastLoginAt = $at;
	}


	public function logoutEverywhere(): void
	{
		$this->sessionVersion++;
	}


	public function isTotpEnabled(): bool
	{
		return $this->totpSecret !== null;
	}


	public function getTotpSecret(): ?string
	{
		return $this->totpSecret;
	}


	public function getTotpEnabledAt(): ?\DateTimeImmutable
	{
		return $this->totpEnabledAt;
	}


	/** zapnutí po ověření prvního kódu (ten se tím spotřebuje) */
	public function enableTotp(string $sealedSecret, int $step, \DateTimeImmutable $at): void
	{
		$this->totpSecret = $sealedSecret;
		$this->totpLastStep = $step;
		$this->totpEnabledAt = $at;
	}


	public function disableTotp(): void
	{
		$this->totpSecret = null;
		$this->totpLastStep = null;
		$this->totpEnabledAt = null;
	}


	/** kód tohoto (nebo staršího) kroku už byl použit – opakované přehrání */
	public function isTotpStepUsed(int $step): bool
	{
		return $this->totpLastStep !== null && $step <= $this->totpLastStep;
	}


	public function useTotpStep(int $step): void
	{
		if ($this->isTotpStepUsed($step)) {
			throw new \App\Model\Shared\DomainError('auth.totp_invalid');
		}
		$this->totpLastStep = $step;
	}


	public function getPasskeyHandle(): ?string
	{
		return $this->passkeyHandle;
	}


	public function assignPasskeyHandle(string $handle): void
	{
		$this->passkeyHandle ??= $handle;
	}
}
