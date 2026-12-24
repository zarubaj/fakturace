<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Account\User;
use Doctrine\ORM\Mapping as ORM;


/**
 * Uložený výsledek uzavřeného roku (vstupy, rozpis, použité parametry, otisk pravidel). Nepřepisuje se:
 * oprava profilu nebo přepočet podle nových parametrů vytvoří nový snapshot, starší zůstávají jako historie.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tax_year_snapshot')]
#[ORM\Index(columns: ['profile_id', 'created_at'])]
class TaxYearSnapshot
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: TaxYearProfile::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private TaxYearProfile $profile;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $asOf;

	#[ORM\Column(type: 'boolean')]
	private bool $isClosed;

	/** @var array<string, mixed> */
	#[ORM\Column(type: 'json')]
	private array $input;

	/** @var array<string, mixed> */
	#[ORM\Column(type: 'json')]
	private array $result;

	#[ORM\Column(type: 'string', length: 64, options: ['fixed' => true])]
	private string $rulesFingerprint;

	/** @var list<array<string, mixed>> */
	#[ORM\Column(type: 'json')]
	private array $parameters;

	#[ORM\Column(type: 'datetime_immutable')]
	private \DateTimeImmutable $createdAt;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;


	public function __construct(
		TaxYearProfile $profile,
		\DateTimeImmutable $asOf,
		bool $isClosed,
		TaxYearInput $input,
		TaxYearResult $result,
		\DateTimeImmutable $createdAt,
		?User $createdBy,
	) {
		$this->profile = $profile;
		$this->asOf = $asOf;
		$this->isClosed = $isClosed;
		$this->input = $input->toArray();
		$data = $result->toArray();
		$this->parameters = $data['parameters'];
		unset($data['parameters']);
		$this->result = $data;
		$this->rulesFingerprint = $result->rulesFingerprint;
		$this->createdAt = $createdAt;
		$this->createdBy = $createdBy;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getProfile(): TaxYearProfile
	{
		return $this->profile;
	}


	public function getAsOf(): \DateTimeImmutable
	{
		return $this->asOf;
	}


	public function isClosed(): bool
	{
		return $this->isClosed;
	}


	/** @return array<string, mixed> */
	public function getInput(): array
	{
		return $this->input;
	}


	/** @return array<string, mixed> výsledek ve tvaru TaxYearResult::toArray() včetně parametrů */
	public function getResult(): array
	{
		return $this->result + ['parameters' => $this->parameters];
	}


	public function getRulesFingerprint(): string
	{
		return $this->rulesFingerprint;
	}


	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}
}
