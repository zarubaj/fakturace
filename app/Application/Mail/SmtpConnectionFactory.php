<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Model\Mail\MailSettings;
use App\Model\Shared\DomainError;


/** Nastavení firmy → spojení pro Mailer (rozšifrování hesla); bez použitelného nastavení chyba mail.not_configured. */
final class SmtpConnectionFactory
{
	public function __construct(
		private readonly SecretSealer $sealer,
	) {
	}


	/** @throws DomainError mail.not_configured | mail.password_unreadable */
	public function create(?MailSettings $settings): SmtpConnection
	{
		if ($settings === null || !$settings->isUsable()) {
			throw new DomainError('mail.not_configured');
		}
		$sealed = $settings->getSmtpPasswordEncrypted();
		$password = null;
		if ($sealed !== null) {
			$password = $this->sealer->open($sealed) ?? throw new DomainError('mail.password_unreadable');
		}
		return new SmtpConnection($settings->getSmtpHost(), $settings->getSmtpPort(), $settings->getSmtpEncryption(), $settings->getSmtpUsername(), $password);
	}
}
