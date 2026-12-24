<?php

declare(strict_types=1);

namespace App\Model\Payment;


/** Stav párování bankovní transakce s doklady (uložený kvůli filtrům, přepočítá ho entita). */
enum MatchStatus: string
{
	/** příchozí platba bez přiřazeného dokladu */
	case Unmatched = 'unmatched';
	/** přiřazená jen část částky */
	case Partial = 'partial';
	case Matched = 'matched';
	/** uživatel ji označil jako nesouvisející s fakturami */
	case Ignored = 'ignored';
	/** odchozí platba (výdaj) – fakturami se nepáruje */
	/** zařazený do kategorie bez dokladu (ručně nebo pravidlem plateb) */
	case Categorized = 'categorized';
}
