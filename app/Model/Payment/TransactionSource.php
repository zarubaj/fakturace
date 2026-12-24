<?php

declare(strict_types=1);

namespace App\Model\Payment;


enum TransactionSource: string
{
	case Import = 'import';
	case Manual = 'manual';
}
