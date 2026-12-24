<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Model\Shared\DomainError;


/** Veřejný rejstřík ekonomických subjektů (ARES) – implementace v Infrastructure, v testech pevná data. */
interface BusinessRegistry
{
	/**
	 * @return RegistrySubjectDto|null null = subjekt s tímto IČO neexistuje
	 * @throws DomainError registry.unavailable (rejstřík neodpovídá)
	 */
	public function findByIco(string $ico): ?RegistrySubjectDto;
}
