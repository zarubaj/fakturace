<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Document\DocumentAttachment;


final readonly class AttachmentDto extends Dto
{
	public function __construct(
		public int $id,
		public string $filename,
		public string $mime,
		public int $size,
		public bool $isPrimary,
		public string $createdAt,
	) {
	}


	public static function from(DocumentAttachment $a): self
	{
		$file = $a->getFile();
		return new self($a->getId(), $file->getFilename(), $file->getMime(), $file->getSize(), $a->isPrimary(), (string) Formats::dateTime($a->getCreatedAt()));
	}


	/** náhled v prohlížeči (PDF, obrázek); původní ISDOC ne */
	public function isPreviewable(): bool
	{
		return $this->isImage() || $this->mime === 'application/pdf';
	}


	public function isImage(): bool
	{
		return str_starts_with($this->mime, 'image/');
	}
}
