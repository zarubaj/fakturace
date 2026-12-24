<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Payment\BankStatementImport;


final readonly class BankStatementImportDto extends Dto
{
	public function __construct(
		public int $id,
		public int $bankAccountId,
		public string $bankAccountName,
		public string $format,
		public string $filename,
		public ?string $statementNumber,
		public ?string $periodFrom,
		public ?string $periodTo,
		public ?string $openingBalance,
		public ?string $closingBalance,
		public string $currency,
		public int $transactionCount,
		public int $importedCount,
		public int $duplicateCount,
		public int $matchedCount,
		public string $createdAt,
		public ?string $createdBy,
	) {
	}


	public static function from(BankStatementImport $i): self
	{
		return new self(
			$i->getId(), $i->getBankAccount()->getId(), $i->getBankAccount()->getName(), $i->getFormat(), $i->getFilename(),
			$i->getStatementNumber(), Formats::date($i->getPeriodFrom()), Formats::date($i->getPeriodTo()),
			$i->getOpeningBalance(), $i->getClosingBalance(), $i->getBankAccount()->getCurrency(),
			$i->getTransactionCount(), $i->getImportedCount(), $i->getDuplicateCount(), $i->getMatchedCount(),
			(string) Formats::dateTime($i->getCreatedAt()), $i->getCreatedBy()?->getName(),
		);
	}
}
