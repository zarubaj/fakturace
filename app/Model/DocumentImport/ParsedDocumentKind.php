<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/** Druh dokladu ve zdrojovém souboru (nezávislý na formátu). Importuje se zatím jen Invoice. */
enum ParsedDocumentKind: string
{
	case Invoice = 'invoice';
	case CreditNote = 'credit_note';
	case DebitNote = 'debit_note';
	case Proforma = 'proforma';
	case TaxDocument = 'tax_document';
	case Other = 'other';
}
