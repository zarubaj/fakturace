<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Pdf\StoredFileRepository;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\DownloadFile;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Application\Upload\UploadFormats;
use App\Model\Company\CompanyRepository;
use App\Model\Company\LogoSize;
use App\Model\File\FileKind;
use App\Model\File\FileStorage;
use App\Model\File\StoredFile;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;


/**
 * Logo firmy do hlavičky PDF: PNG nebo JPEG (typ podle obsahu; HEIC, AVIF a WebP se převedou na PNG, umí-li to
 * server – UploadFormats), nejvýš 1 MB a 4000 × 4000 px. Každé nahrání je
 * nový soubor `<účet>/<firma>/logo/<sha256>.<přípona>`; odebrání jen zruší vazbu – soubory zůstávají, protože
 * vystavené doklady si nesou snapshot loga (regenerace PDF dá shodný dokument).
 */
final class CompanyLogoHandler
{
	public const int MaxBytes = 1024 * 1024;
	public const int MaxPixels = 4000;

	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly StoredFileRepository $files,
		private readonly FileStorage $storage,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly UploadFormats $formats,
	) {
	}


	/** @param array<mixed> $input CompanyInputs::logo() */
	public function upload(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireScope('settings:write');
		$v = InputValidator::validate(CompanyInputs::logo(), $input);
		$content = base64_decode((string) $v['content'], true);
		if ($content === false) {
			throw ValidationFailed::field('content', 'base64');
		}
		return $this->uploadContent($ctx, (string) $v['filename'], $content);
	}


	/** soubor z webového formuláře (už dekódovaný) */
	public function uploadContent(TenantContext $ctx, string $filename, string $content): CompanyDto
	{
		$ctx->requireScope('settings:write');
		['content' => $content, 'mime' => $mime, 'filename' => $filename] = $this->check($content, $filename);
		return $this->transaction->run(function () use ($ctx, $filename, $content, $mime): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$extension = UploadFormats::extension($mime);
			$path = sprintf('%d/%d/logo/%s.%s', $company->getAccountId(), $company->getId(), hash('sha256', $content), $extension);
			$name = mb_substr(trim(basename(str_replace('\\', '/', $filename))) ?: 'logo.' . $extension, 0, 255);
			$file = new StoredFile($company->getAccountId(), $company->getId(), FileKind::Logo, $path, $name, $mime, $content);
			$this->storage->write($path, $content);
			$this->files->add($file);
			$this->transaction->flush();
			$company->setLogo($file);
			$this->audit->record($ctx, 'company.logo_uploaded', 'company', $company->getId(), ['fileId' => $file->getId(), 'filename' => $name]);
			return CompanyDto::from($company);
		});
	}


	/**
	 * Velikost loga na konceptech a nově vystavených dokladech (vystavené si nesou svou).
	 * @param array<mixed> $input CompanyInputs::logoSize()
	 */
	public function resize(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireScope('settings:write');
		$size = LogoSize::from((string) InputValidator::validate(CompanyInputs::logoSize(), $input)['size']);
		return $this->transaction->run(function () use ($ctx, $size): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			if ($company->getLogoSize() !== $size) {
				$company->setLogoSize($size);
				$this->audit->record($ctx, 'company.logo_resized', 'company', $company->getId(), ['size' => $size->value]);
			}
			return CompanyDto::from($company);
		});
	}


	public function remove(TenantContext $ctx): CompanyDto
	{
		$ctx->requireScope('settings:write');
		return $this->transaction->run(function () use ($ctx): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			if ($company->getLogo() !== null) {
				$company->setLogo(null);
				$this->audit->record($ctx, 'company.logo_removed', 'company', $company->getId());
			}
			return CompanyDto::from($company);
		});
	}


	/** @throws NotFound firma nemá logo */
	public function download(TenantContext $ctx): DownloadFile
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$file = $company->getLogo() ?? throw NotFound::entity('logo', $company->getId());
		$content = $this->storage->read($file->getPath()) ?? throw NotFound::entity('logo', $company->getId());
		return new DownloadFile($file->getFilename(), $file->getMime(), $content);
	}


	/**
	 * Logo v PNG / JPG; jiné obrázky, které server umí převést (HEIC, AVIF, WebP), se převedou na PNG.
	 * @return array{content: string, mime: string, filename: string}
	 * @throws DomainError prázdný, příliš velký, jiný typ nebo poškozený obrázek
	 */
	private function check(string $content, string $filename): array
	{
		if ($content === '') {
			throw new DomainError('company.logo_empty');
		}
		if (strlen($content) > self::MaxBytes) {
			throw new DomainError('company.logo_too_large', ['max' => '1 MB']);
		}
		$allowed = $this->formats->logo();
		try {
			$upload = $this->formats->normalize($allowed, $content, $filename);
		} catch (\RuntimeException) {
			throw new DomainError('company.logo_invalid_image', ['max' => self::MaxPixels]);
		}
		if ($upload === null) {
			throw new DomainError('company.logo_invalid_type', ['formats' => UploadFormats::labels($allowed)]);
		}
		$size = @getimagesizefromstring($upload['content']);
		if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > self::MaxPixels || $size[1] > self::MaxPixels) {
			throw new DomainError('company.logo_invalid_image', ['max' => self::MaxPixels]);
		}
		return $upload;
	}
}
