<?php

declare(strict_types=1);

namespace App\Model\Company;


enum LegalForm: string
{
	case Individual = 'individual';
	case LegalEntity = 'legal_entity';
}
