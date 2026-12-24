<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\Dto;


/**
 * Ověření dodavatele přijatého dokladu v Registru plátců DPH: ručení za DPH (§ 109)
 * hrozí, když je dodavatel nespolehlivý plátce, nebo se platí na účet, který nemá zveřejněný. Jen informace.
 */
final readonly class SupplierVatCheckDto extends Dto
{
	/** @param list<string> $warnings */
	public function __construct(
		/** false = neověřováno (firma není k DUZP plátcem, dodavatel bez českého DIČ, registr nedostupný) */
		public bool $checked,
		/** unreliable | account_not_published | not_payer */
		public array $warnings = [],
		public ?string $unreliableSince = null,
		/** důvod neověření: not_payer_company | no_dic | unavailable */
		public ?string $skipped = null,
	) {
	}
}
