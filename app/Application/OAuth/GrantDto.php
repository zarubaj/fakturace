<?php

declare(strict_types=1);

namespace App\Application\OAuth;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


final readonly class GrantDto extends Dto
{
	/** @param list<string> $scopes */
	public function __construct(
		public int $id,
		public string $clientId,
		public string $clientName,
		public ?string $sourceHost,
		#[ListOf('string')]
		public array $scopes,
		public string $grantedAt,
		public ?string $lastUsedAt,
	) {
	}
}
