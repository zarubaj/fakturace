<?php

declare(strict_types=1);

namespace App\Model\Company;


enum PaymentMethodCode: string
{
	case Transfer = 'transfer';
	case Cash = 'cash';
	case Card = 'card';
	case Other = 'other';
}
