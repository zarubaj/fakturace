<?php

declare(strict_types=1);

namespace App\Application\Shared;


final readonly class FieldError
{
	/** @param array<string, string|int> $params */
	public function __construct(
		public string $field,
		public string $code,
		public array $params = [],
	) {
	}
}
