<?php

declare(strict_types=1);

namespace App\Application\Mail;


/** Odeslání e-mailu přes SMTP firmy; implementace v Infrastructure\Mail (nette/mail), v testech CollectingMailer. */
interface Mailer
{
	/**
	 * @return string Message-ID odeslané zprávy
	 * @throws MailSendFailed
	 */
	public function send(SmtpConnection $smtp, MailMessage $message): string;
}
