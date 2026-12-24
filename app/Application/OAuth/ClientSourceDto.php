<?php

declare(strict_types=1);

namespace App\Application\OAuth;

use App\Application\Shared\Dto;


final readonly class ClientSourceDto extends Dto
{
	public function __construct(
		public int $id,
		public string $hostPattern,
		public bool $enabled,
	) {
	}
}
