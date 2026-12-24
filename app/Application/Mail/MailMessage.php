<?php

declare(strict_types=1);

namespace App\Application\Mail;


/** Zpráva k odeslání (Mailer). */
final readonly class MailMessage
{
	/**
	 * @param list<string> $to
	 * @param list<string> $cc
	 * @param list<string> $bcc
	 * @param list<MailAttachment> $attachments
	 */
	public function __construct(
		public string $fromEmail,
		public string $fromName,
		public array $to,
		public array $cc,
		public array $bcc,
		public ?string $replyTo,
		public string $subject,
		public string $html,
		public string $text,
		public array $attachments = [],
	) {
	}
}
