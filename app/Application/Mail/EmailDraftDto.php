<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Předvyplnění dialogu odeslání: šablona podle stavu dokladu, příjemci z kontaktu, vykreslený text. */
final readonly class EmailDraftDto extends Dto
{
	/**
	 * @param list<string> $to
	 * @param list<string> $allowedTemplates
	 */
	public function __construct(
		public string $templateType,
		#[ListOf('string')]
		public array $allowedTemplates,
		#[ListOf('string')]
		public array $to,
		public string $subject,
		public string $bodyHtml,
		public string $bodyText,
		public bool $attachPdf,
		/** firma má použitelné nastavení SMTP */
		public bool $mailUsable,
	) {
	}
}
