<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;

use App\Model\Shared\DomainError;


/** Soubor dokladu nejde přečíst – kód pro překlad (errors.import.parse.*). */
final class DocumentParseError extends DomainError
{
	/** @param array<string, string|int> $params */
	public static function of(string $code, array $params = []): self
	{
		return new self('import.parse.' . $code, $params);
	}
}
