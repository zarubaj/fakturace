<?php

declare(strict_types=1);

namespace App\Model\Document;


enum DocumentStatus: string
{
	case Draft = 'draft';
	case Issued = 'issued';
	case Cancelled = 'cancelled';
}
