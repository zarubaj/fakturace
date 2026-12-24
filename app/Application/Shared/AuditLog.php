<?php

declare(strict_types=1);

namespace App\Application\Shared;


interface AuditLog
{
	/** @param array<string, mixed> $payload */
	public function record(TenantContext $context, string $action, string $entityType, ?int $entityId, array $payload = []): void;


	/** @return list<AuditEntryDto> historie entity v rámci účtu, od nejstarší */
	public function history(int $accountId, string $entityType, int $entityId): array;
}
