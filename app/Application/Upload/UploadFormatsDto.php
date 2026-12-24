<?php

declare(strict_types=1);

namespace App\Application\Upload;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Formáty, které server přijme – podle knihoven serveru (převod HEIC/AVIF/WebP jen s Imagickem / GD). */
final readonly class UploadFormatsDto extends Dto
{
	/**
	 * @param list<UploadFormatDto> $attachments
	 * @param list<UploadFormatDto> $logo
	 */
	public function __construct(
		/** přílohy přijatých dokladů (add_document_attachment, max. 10 MB) */
		#[ListOf(UploadFormatDto::class)]
		public array $attachments,
		/** logo firmy (upload_company_logo, max. 1 MB) */
		#[ListOf(UploadFormatDto::class)]
		public array $logo,
	) {
	}
}
