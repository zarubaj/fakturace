<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * OAuth klient. Registrovaný patří účtu (account_id); CIMD klient je sdílená cache metadat staženého dokumentu
 * (account_id NULL) – povolení podle allowlistu zdrojů se ověřuje pro konkrétní účet při autorizaci.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_client')]
#[ORM\Index(columns: ['account_id'])]
class OAuthClient implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	/** client_id (registrovaný: náhodný řetězec, CIMD: URL dokumentu) */
	#[ORM\Column(type: 'string', length: 255, unique: true)]
	private string $identifier;

	#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
	private ?int $accountId;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'enum', enumType: ClientKind::class, options: ['values' => ['registered', 'cimd']])]
	private ClientKind $kind;

	#[ORM\Column(type: 'boolean')]
	private bool $isConfidential;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $secretHash = null;

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $redirectUris;

	/** @var list<string> povolené scopes */
	#[ORM\Column(type: 'json')]
	private array $scopes;

	#[ORM\Column(type: 'string', length: 1024, nullable: true)]
	private ?string $metadataUrl = null;

	/** @var array<string, mixed>|null */
	#[ORM\Column(type: 'json', nullable: true)]
	private ?array $metadata = null;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $metadataFetchedAt = null;

	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $active = true;


	/**
	 * @param list<string> $redirectUris
	 * @param list<string> $scopes
	 */
	public function __construct(string $identifier, ?int $accountId, string $name, ClientKind $kind, bool $isConfidential, array $redirectUris, array $scopes)
	{
		$this->identifier = $identifier;
		$this->accountId = $accountId;
		$this->name = $name;
		$this->kind = $kind;
		$this->isConfidential = $isConfidential;
		$this->redirectUris = $redirectUris;
		$this->scopes = $scopes;
	}


	/**
	 * @param list<string> $redirectUris
	 * @param list<string> $scopes
	 */
	public function update(string $name, bool $isConfidential, array $redirectUris, array $scopes, bool $active): void
	{
		$this->name = $name;
		$this->isConfidential = $isConfidential;
		$this->redirectUris = $redirectUris;
		$this->scopes = $scopes;
		$this->active = $active;
	}


	public function setSecretHash(?string $hash): void
	{
		$this->secretHash = $hash;
	}


	/**
	 * @param array<string, mixed> $metadata
	 * @param list<string> $redirectUris
	 * @param list<string> $scopes
	 */
	public function refreshMetadata(string $name, array $metadata, array $redirectUris, array $scopes, \DateTimeImmutable $now): void
	{
		$this->name = $name;
		$this->metadataUrl = $this->identifier;
		$this->metadata = $metadata;
		$this->redirectUris = $redirectUris;
		$this->scopes = $scopes;
		$this->metadataFetchedAt = $now;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getIdentifier(): string
	{
		return $this->identifier;
	}


	public function getAccountId(): ?int
	{
		return $this->accountId;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getKind(): ClientKind
	{
		return $this->kind;
	}


	public function isConfidential(): bool
	{
		return $this->isConfidential;
	}


	public function getSecretHash(): ?string
	{
		return $this->secretHash;
	}


	/** @return list<string> */
	public function getRedirectUris(): array
	{
		return $this->redirectUris;
	}


	/** @return list<string> */
	public function getScopes(): array
	{
		return $this->scopes;
	}


	public function getMetadataUrl(): ?string
	{
		return $this->metadataUrl;
	}


	/** @return array<string, mixed>|null */
	public function getMetadata(): ?array
	{
		return $this->metadata;
	}


	public function getMetadataFetchedAt(): ?\DateTimeImmutable
	{
		return $this->metadataFetchedAt;
	}


	public function isActive(): bool
	{
		return $this->active;
	}


	/** host zdroje (CIMD: host URL client_id) */
	public function getSourceHost(): ?string
	{
		return $this->kind === ClientKind::Cimd ? parse_url($this->identifier, PHP_URL_HOST) ?: null : null;
	}
}
