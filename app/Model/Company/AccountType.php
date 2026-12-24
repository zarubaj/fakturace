<?php

declare(strict_types=1);

namespace App\Model\Company;


/** Typ peněžního účtu firmy: bankovní účet, nebo pokladna (hotovost; zatím jen model). */
enum AccountType: string
{
	case Bank = 'bank';
	case Cash = 'cash';
}
