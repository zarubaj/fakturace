<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Mail\Mailer;
use App\Application\Mail\MailMessage;
use App\Application\Mail\MailSendFailed;
use App\Application\Mail\SmtpConnection;


/** Mailer pro testy (config/test.neon): zprávy sbírá do paměti, volitelně simuluje chybu SMTP. */
final class CollectingMailer implements Mailer
{
	/** @var list<array{smtp: SmtpConnection, message: MailMessage}> */
	public array $sent = [];

	public ?string $failWith = null;


	public function send(SmtpConnection $smtp, MailMessage $message): string
	{
		if ($this->failWith !== null) {
			throw new MailSendFailed($this->failWith);
		}
		$this->sent[] = ['smtp' => $smtp, 'message' => $message];
		return 'test-' . count($this->sent) . '@fakturace.test';
	}


	public function last(): MailMessage
	{
		$last = end($this->sent);
		return $last === false ? throw new \LogicException('Žádný e-mail nebyl odeslán.') : $last['message'];
	}
}
