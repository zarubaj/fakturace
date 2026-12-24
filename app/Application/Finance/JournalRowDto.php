<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\Dto;


/**
 * Řádek peněžního deníku (CZK): úhrada dokladu rozpočítaná na kategorii, zařazený pohyb bez dokladu, nebo pohyb
 * k zařazení (kind = uncategorized – do součtů se nepočítá). Právě jeden ze sloupců částek je nenulový.
 */
final readonly class JournalRowDto extends Dto
{
	public function __construct(
		public string $date,
		/** payment | transaction | uncategorized */
		public string $kind,
		/** income | expense */
		public string $direction,
		public string $amount,
		public ?int $documentId,
		/** issued | received */
		public ?string $documentDirection,
		public ?string $documentNumber,
		public ?string $supplierNumber,
		public ?int $transactionId,
		public string $counterparty,
		public string $description,
		public ?int $categoryId,
		public ?string $categoryName,
		public ?string $groupName,
		/** taxable | non_taxable | personal | transfer; null u pohybu k zařazení */
		public ?string $taxTreatment,
		public string $incomeTaxable,
		public string $incomeNonTaxable,
		public string $expenseTaxable,
		public string $expenseNonTaxable,
		public string $transfer,
		public ?string $bankAccountName,
	) {
	}
}
