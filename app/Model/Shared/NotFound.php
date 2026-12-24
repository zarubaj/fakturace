<?php

declare(strict_types=1);

namespace App\Model\Shared;


/** Záznam neexistuje nebo nepatří tenantovi (navenek se obojí neliší – 404). */
final class NotFound extends DomainError
{
	public static function entity(string $entity, int|string $id): self
	{
		return new self('common.not_found', ['entity' => $entity, 'id' => (string) $id]);
	}
}
