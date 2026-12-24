<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Mail\MailTemplate;
use App\Model\Mail\MailTemplateContent;
use App\Model\Mail\MailTemplateType;


final readonly class MailTemplateDto extends Dto
{
	public function __construct(
		/** invoice_issued | invoice_paid | payment_reminder | invoice_cancelled */
		public string $type,
		public string $subject,
		public string $bodyHtml,
		/** null = odvozuje se z HTML */
		public ?string $bodyText,
		public bool $attachPdf,
		/** true = výchozí text (firma šablonu neupravila) */
		public bool $isDefault,
		public ?string $updatedAt,
		public ?string $updatedBy,
	) {
	}


	public static function from(MailTemplateType $type, ?MailTemplate $template, MailTemplateContent $content): self
	{
		return new self(
			$type->value, $content->subject, $content->bodyHtml, $content->bodyText, $content->attachPdf,
			$template === null, Formats::dateTime($template?->getUpdatedAt()), $template?->getUpdatedBy()?->getName(),
		);
	}
}
