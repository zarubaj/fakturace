<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/** Způsob úhrady ve zdrojovém souboru – mapuje se na způsob úhrady firmy se stejným kódem. */
enum ParsedPaymentMeans: string
{
	case Transfer = 'transfer';
	case Cash = 'cash';
	case Card = 'card';
	case Other = 'other';
}
