<?php

declare(strict_types=1);

namespace App\Model\Bank;

use App\Model\Shared\DomainError;


/** Soubor výpisu nejde přečíst – kód pro překlad (errors.bank.parse.*), řádek v parametrech. */
final class StatementParseError extends DomainError
{
	public static function at(string $code, int $line): self
	{
		return new self('bank.parse.' . $code, ['line' => $line]);
	}
}
