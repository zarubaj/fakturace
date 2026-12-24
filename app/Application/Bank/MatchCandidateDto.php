<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\Document;


/** Doklad nabízený k ručnímu přiřazení pohybu (u příchozího vydaná faktura, u odchozího přijatý doklad). */
final readonly class MatchCandidateDto extends Dto
{
	public function __construct(
		public int $documentId,
		public ?string $number,
		public string $customerName,
		public ?string $variableSymbol,
		public string $issueDate,
		public string $dueDate,
		public string $total,
		public string $remainingAmount,
		public string $currency,
		/** shoda variabilního symbolu */
		public bool $variableSymbolMatch,
		/** zbývající částka faktury = nepřiřazená částka transakce (u cizí měny v toleranci odhadu) */
		public bool $amountMatch,
		/** protiúčet pohybu je mezi bankovními účty kontaktu dokladu */
		public bool $accountMatch = false,
		/** issued | received */
		public string $direction = 'issued',
		/** číslo dokladu dodavatele (přijatý doklad) */
		public ?string $supplierNumber = null,
		/** invoice | proforma (výzva k úhradě) | correction (opravný doklad – vrácení peněz) | receipt */
		public string $documentType = 'invoice',
	) {
	}


	public static function from(Document $d, bool $variableSymbolMatch, bool $amountMatch, bool $accountMatch = false): self
	{
		$party = $d->isReceived() ? $d->getSupplier() : $d->getCustomer();
		return new self(
			$d->getId(), $d->getNumber(), $party->name, $d->getVariableSymbol(), $d->getIssueDate()->format('Y-m-d'),
			$d->getDueDate()->format('Y-m-d'), Formats::amount($d->getTotal()), Formats::amount($d->remainingAmount()),
			$d->getCurrency(), $variableSymbolMatch, $amountMatch, $accountMatch, $d->getDirection()->value, $d->getSupplierNumber(), $d->getType()->value,
		);
	}
}
