<?php

declare(strict_types=1);

namespace App\Infrastructure\Audit;

use App\Application\Shared\AuditEntryDto;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Model\Audit\AuditLogEntry;
use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;


/** Zápis do audit_log ve stejné transakci jako akce (persist, flush provede Transaction). */
final class DoctrineAuditLog implements AuditLog
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly Clock $clock,
	) {
	}


	public function record(TenantContext $context, string $action, string $entityType, ?int $entityId, array $payload = []): void
	{
		$this->em->persist(new AuditLogEntry(
			$context->accountId,
			$context->companyId,
			$context->userId,
			$context->oauthClientId,
			$context->channel,
			$action,
			$entityType,
			$entityId,
			$payload,
			$this->clock->now(),
		));
	}


	public function history(int $accountId, string $entityType, int $entityId): array
	{
		$rows = $this->em->getConnection()->fetchAllAssociative(
			'SELECT a.action, a.channel, a.user_id, u.name AS user_name, a.oauth_client_id, a.payload, a.created_at
			FROM audit_log a LEFT JOIN user u ON u.id = a.user_id
			WHERE a.account_id = ? AND a.entity_type = ? AND a.entity_id = ?
			ORDER BY a.created_at, a.id',
			[$accountId, $entityType, $entityId],
		);
		return array_map(static fn(array $r): AuditEntryDto => new AuditEntryDto(
			(string) $r['action'],
			(string) $r['channel'],
			$r['user_id'] === null ? null : (int) $r['user_id'],
			$r['user_name'] === null ? null : (string) $r['user_name'],
			$r['oauth_client_id'] === null ? null : (string) $r['oauth_client_id'],
			(array) json_decode((string) $r['payload'], true),
			new \DateTimeImmutable((string) $r['created_at'], new \DateTimeZone('Europe/Prague'))->format(\DATE_ATOM),
		), $rows);
	}
}
