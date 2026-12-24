<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Model\Mail\SmtpEncryption;


/** Přihlašovací údaje SMTP pro jedno odeslání (heslo už rozšifrované, nikdy se neloguje). */
final readonly class SmtpConnection
{
	public function __construct(
		public string $host,
		public int $port,
		public SmtpEncryption $encryption,
		public ?string $username,
		#[\SensitiveParameter]
		public ?string $password,
	) {
	}
}
