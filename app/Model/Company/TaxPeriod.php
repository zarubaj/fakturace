<?php

declare(strict_types=1);

namespace App\Model\Company;


/** Zdaňovací období plátce DPH (§ 99, § 99a ZDPH). */
enum TaxPeriod: string
{
	case Month = 'month';
	case Quarter = 'quarter';
}
