<?php

declare(strict_types=1);

namespace App\Infrastructure\Api;

use Doctrine\ORM\Mapping as ORM;


/** Idempotence POST …/issue a …/payments: stejný klíč do 24 h vrátí původní odpověď. */
#[ORM\Entity]
#[ORM\Table(name: 'idempotency_key')]
#[ORM\UniqueConstraint(columns: ['account_id', 'idempotency_key'])]
class IdempotencyKey
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;


	/** @param array{status: int, body: mixed} $response */
	public function __construct(
		#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
		private int $accountId,
		#[ORM\Column(name: 'idempotency_key', type: 'string', length: 255)]
		private string $key,
		#[ORM\Column(type: 'string', length: 64, options: ['fixed' => true])]
		private string $requestHash,
		#[ORM\Column(type: 'json')]
		private array $response,
		#[ORM\Column(type: 'datetime_immutable')]
		private \DateTimeImmutable $createdAt,
	) {
	}


	public function getRequestHash(): string
	{
		return $this->requestHash;
	}


	/** @return array{status: int, body: mixed} */
	public function getResponse(): array
	{
		return $this->response;
	}


	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}
}
