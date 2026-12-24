<?php

declare(strict_types=1);

namespace App\Model\Tax;


/** Důvod vedlejší činnosti – jen informační (výpočet ho nepoužívá). */
enum SideActivityReason: string
{
	case Employment = 'employment';
	case Pension = 'pension';
	case Parental = 'parental';
	case Care = 'care';
	case Student = 'student';
	case Other = 'other';
}
