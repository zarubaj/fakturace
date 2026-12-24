<?php

declare(strict_types=1);

namespace App\Model\Finance;


/**
 * Daňový režim kategorie v daňové evidenci (§ 7b ZDP): daňový příjem/výdaj, nedaňový (pojistné OSVČ, daň z příjmů,
 * reprezentace…), osobní (výběr / vklad podnikatele), průběžná položka (převod mezi vlastními účty).
 */
enum TaxTreatment: string
{
	case Taxable = 'taxable';
	case NonTaxable = 'non_taxable';
	case Personal = 'personal';
	case Transfer = 'transfer';
}
