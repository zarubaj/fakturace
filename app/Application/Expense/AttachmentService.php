<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Pdf\StoredFileRepository;
use App\Application\Upload\UploadFormats;
use App\Model\Account\User;
use App\Model\Document\Document;
use App\Model\Document\DocumentAttachment;
use App\Model\File\FileKind;
use App\Model\File\FileStorage;
use App\Model\File\StoredFile;
use App\Model\Shared\DomainError;


/**
 * Uložení přílohy dokladu: typ podle obsahu – PDF, JPEG, PNG a obrázky, které server umí převést na JPEG
 * (HEIC/HEIF, AVIF, WebP podle Imagicku a GD, UploadFormats); ostatní odmítnout. Limit 10 MB,
 * cesta `<účet>/<firma>/<rok>/attachments/<doklad>-<n>.<přípona>`.
 */
final class AttachmentService
{
	public const int MaxBytes = 10 * 1024 * 1024;


	public function __construct(
		private readonly FileStorage $storage,
		private readonly StoredFileRepository $files,
		private readonly UploadFormats $formats,
	) {
	}


	/** @throws DomainError neplatný / příliš velký soubor, formát bez podpory serveru, limit počtu */
	public function attach(Document $document, string $filename, string $content, ?User $user): DocumentAttachment
	{
		if ($content === '') {
			throw new DomainError('attachment.empty');
		}
		if (strlen($content) > self::MaxBytes) {
			throw new DomainError('attachment.too_large', ['max' => '10 MB']);
		}
		$name = trim(basename(str_replace('\\', '/', $filename))) ?: 'priloha';
		$allowed = $this->formats->attachments();
		try {
			$upload = $this->formats->normalize($allowed, $content, $name);
		} catch (\RuntimeException) {
			throw new DomainError('attachment.invalid_image');
		}
		if ($upload === null) {
			$detected = UploadFormats::detect($content);
			throw match (true) {
				$detected === UploadFormats::Heic => new DomainError('attachment.heic_unsupported', ['formats' => UploadFormats::labels($allowed)]),
				$detected !== null => new DomainError('attachment.format_unsupported', ['format' => (string) UploadFormats::label($detected), 'formats' => UploadFormats::labels($allowed)]),
				default => new DomainError('attachment.invalid_type', ['formats' => UploadFormats::labels($allowed)]),
			};
		}
		$company = $document->getCompany();
		$year = ($document->getReceivedAt() ?? $document->getIssueDate())->format('Y');
		$sequence = count($document->getAttachments()) + 1;
		$path = sprintf('%d/%d/%s/attachments/%d-%d-%s.%s', $company->getAccountId(), $company->getId(), $year, $document->getId(), $sequence, bin2hex(random_bytes(4)), UploadFormats::extension($upload['mime']));
		$file = new StoredFile($company->getAccountId(), $company->getId(), FileKind::Attachment, $path, mb_substr($upload['filename'], 0, 255), $upload['mime'], $upload['content']);
		$attachment = $document->addAttachment($file, $user);
		$this->storage->write($path, $upload['content']);
		$this->files->add($file);
		return $attachment;
	}


	public function detach(Document $document, DocumentAttachment $attachment): void
	{
		$document->removeAttachment($attachment);
		$this->storage->delete($attachment->getFile()->getPath());
		$this->files->remove($attachment->getFile());
	}
}
