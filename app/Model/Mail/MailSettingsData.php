<?php

declare(strict_types=1);

namespace App\Model\Mail;


/** Nastavení odesílání firmy (UpdateMailSettings); heslo už zašifrované, null = ponechat stávající. */
final readonly class MailSettingsData
{
	public function __construct(
		public bool $enabled,
		public string $smtpHost,
		public int $smtpPort,
		public SmtpEncryption $smtpEncryption,
		public ?string $smtpUsername,
		public ?string $sealedPassword,
		public bool $clearPassword,
		public string $fromEmail,
		public string $fromName,
		public ?string $replyTo,
		public bool $bccSelf,
	) {
	}
}
