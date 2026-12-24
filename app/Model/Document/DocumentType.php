<?php

declare(strict_types=1);

namespace App\Model\Document;


/** Typ dokladu (číselné řady jsou univerzální). */
enum DocumentType: string
{
	case Invoice = 'invoice';
	case Proforma = 'proforma';
	case TaxDocument = 'tax_document';
	case Correction = 'correction';
	case Quote = 'quote';
	case Order = 'order';
	case Receipt = 'receipt';


	/**
	 * Účetní (daňový) doklad vstupuje do reportů – příjmy a obrat, peněžní deník, statistiky, Daňový přehled, přehled.
	 * Výzva k úhradě (proforma), nabídka a objednávka jsou jen podklady: nevstupují nikam, ani jejich platby (ADR 0008).
	 */
	public function isAccounting(): bool
	{
		return match ($this) {
			self::Invoice, self::TaxDocument, self::Correction, self::Receipt => true,
			self::Proforma, self::Quote, self::Order => false,
		};
	}


	/** @return list<string> hodnoty účetních typů (pro SQL podmínku reportů) */
	public static function accountingValues(): array
	{
		return array_values(array_map(
			static fn(self $t): string => $t->value,
			array_filter(self::cases(), static fn(self $t): bool => $t->isAccounting()),
		));
	}
}
