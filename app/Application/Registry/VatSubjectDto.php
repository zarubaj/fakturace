<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Application\Shared\Dto;


/**
 * Subjekt z Registru plátců DPH (Finanční správa). Registr nevrací datum registrace – to se zadává ručně
 * podle rozhodnutí finančního úřadu.
 */
final readonly class VatSubjectDto extends Dto
{
	/** @param list<string> $bankAccounts */
	public function __construct(
		/** DIČ s prefixem CZ */
		public string $dic,
		/** payer | identified | group (skupina DPH) | unreliable_person | not_found */
		public string $type,
		/** nespolehlivý plátce (§ 106a) */
		public bool $unreliable,
		/** datum zveřejnění nespolehlivosti */
		public ?string $unreliableSince,
		/** číslo místně příslušného finančního úřadu */
		public ?string $taxOffice,
		public ?string $name,
		/** zveřejněné bankovní účty (číslo/kód banky nebo IBAN), bez ukončených */
		public array $bankAccounts,
	) {
	}


	public function isFound(): bool
	{
		return $this->type !== 'not_found';
	}


	/** plátce DPH (i člen skupiny) */
	public function isPayer(): bool
	{
		return in_array($this->type, ['payer', 'group'], true);
	}
}
