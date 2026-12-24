<?php

declare(strict_types=1);

namespace App\Model\Mail;


enum SmtpEncryption: string
{
	case None = 'none';
	/** implicitní TLS (SMTPS, obvykle port 465) */
	case Ssl = 'ssl';
	/** STARTTLS (obvykle port 587) */
	case Tls = 'tls';
}
