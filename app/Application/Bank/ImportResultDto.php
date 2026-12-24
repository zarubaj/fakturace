<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Výsledek importu souboru (soubor může obsahovat více výpisů). */
final readonly class ImportResultDto extends Dto
{
	/**
	 * @param list<BankStatementImportDto> $imports
	 * @param list<string> $skippedRules
	 */
	public function __construct(
		public string $format,
		#[ListOf(BankStatementImportDto::class)]
		public array $imports,
		public int $importedCount,
		public int $duplicateCount,
		/** automaticky spárované (jen u účtů se zapnutým párováním) */
		public int $matchedCount,
		/** zařazeno pravidly plateb */
		public int $categorizedCount = 0,
		/** vyhověly pravidlu, ale jeho kategorie není pro směr pohybu nebo je neaktivní */
		public int $skippedCount = 0,
		/** názvy pravidel, kterých se to týká */
		public array $skippedRules = [],
	) {
	}
}
