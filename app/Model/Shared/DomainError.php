<?php

declare(strict_types=1);

namespace App\Model\Shared;


/**
 * Porušení doménového pravidla. Nese kód pro překlad (např. `invoice.issue.no_items`) a parametry;
 * text se překládá až v adaptéru (presenter, REST, MCP).
 */
class DomainError extends \DomainException
{
	/** @param array<string, string|int> $params */
	public function __construct(
		public readonly string $errorCode,
		public readonly array $params = [],
		?\Throwable $previous = null,
	) {
		parent::__construct($errorCode, 0, $previous);
	}
}
