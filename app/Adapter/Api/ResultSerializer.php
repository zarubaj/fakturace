<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Application\Shared\Dto;
use App\Application\Shared\Paginated;


/** Výsledek služby → JSON-serializovatelná data (DTO, seznam DTO, stránkovaný seznam). */
final class ResultSerializer
{
	public static function toArray(mixed $result): mixed
	{
		return match (true) {
			$result instanceof Dto => $result->toArray(),
			$result instanceof Paginated => $result->toArray(static fn(mixed $item): mixed => self::toArray($item)),
			is_array($result) => array_map(self::toArray(...), $result),
			default => $result,
		};
	}
}
