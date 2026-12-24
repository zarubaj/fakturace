<?php

declare(strict_types=1);

namespace App\Model\Payment;


enum PaymentRuleDirection: string
{
	case In = 'in';
	case Out = 'out';
	case Any = 'any';
}
