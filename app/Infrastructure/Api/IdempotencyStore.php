<?php

declare(strict_types=1);

namespace App\Infrastructure\Api;

use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;


/** Idempotency-Key: stejný klíč a požadavek do 24 h vrátí uloženou odpověď; jiný požadavek se stejným klíčem 422. */
final class IdempotencyStore
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly Clock $clock,
	) {
	}


	/** @return array{status: int, body: mixed, conflict: bool}|null */
	public function find(int $accountId, string $key, string $requestHash): ?array
	{
		$since = $this->clock->now()->modify('-24 hours');
		$row = $this->em->getRepository(IdempotencyKey::class)->findOneBy(['accountId' => $accountId, 'key' => $key]);
		if ($row === null || $row->getCreatedAt() < $since) {
			if ($row !== null) {
				$this->em->remove($row);
				$this->em->flush();
			}
			return null;
		}
		return $row->getResponse() + ['conflict' => !hash_equals($row->getRequestHash(), $requestHash)];
	}


	public function save(int $accountId, string $key, string $requestHash, int $status, mixed $body): void
	{
		$this->em->persist(new IdempotencyKey($accountId, mb_substr($key, 0, 255), $requestHash, ['status' => $status, 'body' => $body], $this->clock->now()));
		$this->em->flush();
	}
}
