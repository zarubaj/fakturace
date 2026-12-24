<?php

declare(strict_types=1);

namespace App\Application\Mail;


/** Příloha e-mailu; s contentId jde o vložený obrázek (multipart/related, v HTML <img src="cid:contentId">). */
final readonly class MailAttachment
{
	public function __construct(
		public string $filename,
		public string $content,
		public string $mimeType,
		public ?string $contentId = null,
	) {
	}
}
