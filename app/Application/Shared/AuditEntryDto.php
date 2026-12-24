<?php

declare(strict_types=1);

namespace App\Application\Shared;


final readonly class AuditEntryDto extends Dto
{
	/** @param array<string, mixed> $payload */
	public function __construct(
		public string $action,
		public string $channel,
		public ?int $userId,
		public ?string $userName,
		public ?string $oauthClientId,
		public array $payload,
		public string $createdAt,
	) {
	}
}
