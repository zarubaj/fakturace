<?php

declare(strict_types=1);

namespace App\Model\Company;


/** Stav firmy vůči DPH k určitému dni – odvozený z intervalů registrace (Company::vatStatusAt). */
enum VatStatus: string
{
	case None = 'none';
	case Identified = 'identified';
	case Payer = 'payer';


	public function isPayer(): bool
	{
		return $this === self::Payer;
	}
}
