<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Model\Shared\DomainError;


/** Neplatný vstup – seznam chyb polí s kódy pro překlad (adaptéry → 422 / chyby formuláře). */
final class ValidationFailed extends DomainError
{
	/** @param list<FieldError> $errors */
	public function __construct(
		public readonly array $errors,
	) {
		parent::__construct('validation.failed');
	}


	/** @param array<string, string|int> $params */
	public static function field(string $field, string $code, array $params = []): self
	{
		return new self([new FieldError($field, $code, $params)]);
	}
}
