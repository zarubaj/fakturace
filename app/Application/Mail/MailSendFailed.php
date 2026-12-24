<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Model\Shared\DomainError;


/** SMTP odmítl spojení nebo zprávu (adaptéry → 502); text chyby serveru je v parametru `error`. */
final class MailSendFailed extends DomainError
{
	public function __construct(string $error, ?\Throwable $previous = null)
	{
		parent::__construct('mail.send_failed', ['error' => mb_substr($error, 0, 500)], $previous);
	}


	public function error(): string
	{
		return (string) $this->params['error'];
	}
}
