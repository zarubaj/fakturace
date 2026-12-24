<?php

declare(strict_types=1);

namespace App\Model\Recurring;


/** Co plánovač s dokladem období udělá. */
enum RecurringIssueMode: string
{
	/** jen koncept k ručnímu vystavení */
	case Draft = 'draft';
	case Issue = 'issue';
	/** vystavit a odeslat e-mailem (bez SMTP jen vystavit) */
	case IssueAndSend = 'issue_and_send';
}
