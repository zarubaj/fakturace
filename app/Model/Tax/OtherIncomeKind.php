<?php

declare(strict_types=1);

namespace App\Model\Tax;


enum OtherIncomeKind: string
{
	/** § 6 – hrubý příjem do základu, sražené zálohy se odečtou od daně, pojistné OSVČ se nepočítá */
	case EmploymentS6 = 'employment_s6';

	/** § 10 – příjem − výdaje (nejméně 0) do základu */
	case OtherS10 = 'other_s10';
}
