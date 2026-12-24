<?php

declare(strict_types=1);

namespace App\Model\Audit;

use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'audit_log')]
#[ORM\Index(columns: ['account_id', 'created_at'])]
#[ORM\Index(columns: ['entity_type', 'entity_id'])]
class AuditLogEntry
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	/**
	 * @param array<string, mixed> $payload
	 */
	public function __construct(
		#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
		private int $accountId,
		#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
		private ?int $companyId,
		#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
		private ?int $userId,
		#[ORM\Column(type: 'string', length: 100, nullable: true)]
		private ?string $oauthClientId,
		#[ORM\Column(type: 'enum', enumType: AuditChannel::class, options: ['values' => ['web', 'api', 'mcp', 'cli']])]
		private AuditChannel $channel,
		#[ORM\Column(type: 'string', length: 60)]
		private string $action,
		#[ORM\Column(type: 'string', length: 60)]
		private string $entityType,
		#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
		private ?int $entityId,
		#[ORM\Column(type: 'json')]
		private array $payload,
		#[ORM\Column(type: 'datetime_immutable')]
		private \DateTimeImmutable $createdAt,
	) {
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getUserId(): ?int
	{
		return $this->userId;
	}


	public function getOauthClientId(): ?string
	{
		return $this->oauthClientId;
	}


	public function getChannel(): AuditChannel
	{
		return $this->channel;
	}


	public function getAction(): string
	{
		return $this->action;
	}


	public function getEntityType(): string
	{
		return $this->entityType;
	}


	public function getEntityId(): ?int
	{
		return $this->entityId;
	}


	/** @return array<string, mixed> */
	public function getPayload(): array
	{
		return $this->payload;
	}


	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}
}
