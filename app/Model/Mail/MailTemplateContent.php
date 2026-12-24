<?php

declare(strict_types=1);

namespace App\Model\Mail;


/** Obsah šablony e-mailu (uložené i výchozí). */
final readonly class MailTemplateContent
{
	public function __construct(
		public string $subject,
		public string $bodyHtml,
		/** null = odvodit z HTML */
		public ?string $bodyText,
		public bool $attachPdf = true,
	) {
	}
}
