<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Application\Shared\ListOf;
use App\Model\Mail\DocumentDelivery;


/** Záznam odeslání dokladu; tělo e-mailu jen v detailu (withBody). */
final readonly class DocumentDeliveryDto extends Dto
{
	/**
	 * @param list<string> $recipients
	 * @param list<string> $cc
	 * @param list<string> $bcc
	 */
	public function __construct(
		public int $id,
		public int $documentId,
		/** email | manual | import */
		public string $method,
		/** sent | failed */
		public string $status,
		public ?string $templateType,
		#[ListOf('string')]
		public array $recipients,
		#[ListOf('string')]
		public array $cc,
		#[ListOf('string')]
		public array $bcc,
		public ?string $subject,
		public ?string $bodyHtml,
		public ?string $bodyText,
		public ?string $attachmentFilename,
		public ?string $messageId,
		public ?string $error,
		public ?string $note,
		public string $sentAt,
		public ?string $userName,
		public string $channel,
	) {
	}


	public static function from(DocumentDelivery $d, bool $withBody = false): self
	{
		return new self(
			$d->getId(), $d->getDocument()->getId(), $d->getMethod()->value, $d->getStatus()->value, $d->getTemplateType()?->value,
			$d->getRecipients(), $d->getCc(), $d->getBcc(), $d->getSubject(),
			$withBody ? $d->getBodyHtml() : null, $withBody ? $d->getBodyText() : null,
			$d->getAttachment()?->getFilename(), $d->getMessageId(), $d->getError(), $d->getNote(),
			(string) Formats::dateTime($d->getSentAt()), $d->getCreatedBy()?->getName(), $d->getChannel()->value,
		);
	}
}
