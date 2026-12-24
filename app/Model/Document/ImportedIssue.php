<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\DocumentImport\DocumentImport;
use App\Model\File\StoredFile;
use App\Model\Shared\BankSnapshot;
use App\Model\Shared\PartySnapshot;
use App\Model\Shared\Rounding;
use Brick\Money\Money;


/**
 * Údaje vystavení převzaté z jiného systému (migrace): původní číslo, DUZP a snapshoty stran tak, jak byly
 * na dokladu – ne z aktuálního nastavení firmy. Document::issueImported() je ověří proti vlastnímu výpočtu.
 */
final readonly class ImportedIssue
{
	public function __construct(
		public string $number,
		public string $variableSymbol,
		public ?\DateTimeImmutable $taxableSupplyDate,
		public PartySnapshot $supplier,
		public bool $supplierVatPayer,
		public ?string $supplierPhone,
		public BankSnapshot $supplierBank,
		public PartySnapshot $customer,
		public Rounding $rounding,
		/** celková částka dokladu ve zdroji – musí souhlasit s výpočtem DocumentCalculator */
		public Money $expectedTotal,
		public DocumentImport $import,
		public ?StoredFile $sourceFile,
	) {
	}
}
