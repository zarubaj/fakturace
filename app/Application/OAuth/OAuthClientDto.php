<?php

declare(strict_types=1);

namespace App\Application\OAuth;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


final readonly class OAuthClientDto extends Dto
{
	/**
	 * @param list<string> $redirectUris
	 * @param list<string> $scopes
	 */
	public function __construct(
		public int $id,
		public string $clientId,
		public string $name,
		/** registered | cimd */
		public string $kind,
		public bool $confidential,
		#[ListOf('string')]
		public array $redirectUris,
		#[ListOf('string')]
		public array $scopes,
		public bool $active,
		public ?string $sourceHost,
		public ?string $metadataFetchedAt,
		/** uložený CIMD dokument (JSON) */
		public ?string $metadata,
	) {
	}
}
