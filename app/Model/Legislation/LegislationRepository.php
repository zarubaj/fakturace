<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use App\Model\Company\LegalForm;


/**
 * Legislativní parametry platné v čase a pro právní formu; výpočet se vždy ptá k datu, nikdy na „aktuální“ hodnotu.
 */
interface LegislationRepository
{
	/** @throws MissingLegislation parametr k datu pro danou právní formu neexistuje */
	public function get(string $key, \DateTimeImmutable $at, LegalForm $form): LegalValue;


	/** @return list<LegalValue> všechny záznamy včetně nahrazených (kontrola integrity, přehled) */
	public function all(): array;
}
