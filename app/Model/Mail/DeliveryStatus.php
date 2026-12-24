<?php

declare(strict_types=1);

namespace App\Model\Mail;


enum DeliveryStatus: string
{
	case Sent = 'sent';
	case Failed = 'failed';
}
