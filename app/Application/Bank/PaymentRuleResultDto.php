<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;


/** Výsledek použití pravidel plateb. */
final readonly class PaymentRuleResultDto extends Dto
{
	/** @param list<string> $skippedRules */
	public function __construct(
		/** prověřené nespárované pohyby */
		public int $checkedCount,
		/** zařazené do kategorie */
		public int $matchedCount,
		/** vyhověly podmínkám pravidla, ale jeho kategorie není pro směr pohybu nebo je neaktivní – zůstaly nespárované */
		public int $skippedCount = 0,
		/** názvy pravidel, kterých se to týká */
		public array $skippedRules = [],
	) {
	}
}
