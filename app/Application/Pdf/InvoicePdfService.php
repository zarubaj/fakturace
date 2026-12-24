<?php

declare(strict_types=1);

namespace App\Application\Pdf;

use App\Application\Invoice\InvoiceDto;
use App\Model\Document\Document;
use App\Model\Document\DocumentStatus;
use App\Model\File\FileKind;
use App\Model\File\FileStorage;
use App\Model\File\StoredFile;
use App\Model\Shared\Clock;
use Nette\Utils\Strings;


/**
 * PDF faktury: vykreslení ze snapshotu dokladu (InvoiceDto) šablonou verze pdf_template_version,
 * archivace při vystavení (var/storage/<účet>/<firma>/invoices/<rok>/), regenerace chybějícího souboru.
 */
final class InvoicePdfService
{
	/** aktuální verze šablony PDF (app/Presentation/Pdf/v3/ – moderní vzhled, logo firmy); změna šablony = nová verze, starší zůstávají pro regeneraci */
	public const string TemplateVersion = 'v3';


	public function __construct(
		private readonly PdfRenderer $renderer,
		private readonly InvoiceHtmlRenderer $html,
		private readonly QrPaymentImage $qr,
		private readonly FileStorage $storage,
		private readonly StoredFileRepository $files,
		private readonly Clock $clock,
	) {
	}


	public function render(Document $document, bool $preview = false): string
	{
		$invoice = InvoiceDto::from($document, $this->clock->today());
		$version = $document->getPdfTemplateVersion() ?? self::TemplateVersion;
		// uhrazená faktura z výzvy QR platbu netiskne (starší faktury beze změny – shodná regenerace PDF)
		$spayd = $invoice->isFromProforma() && $invoice->remainingAmount === '0.00' ? null : SpaydBuilder::forInvoice($invoice);
		$qrPng = $spayd === null ? null : $this->qr->png($spayd, 300);
		$html = $this->html->render($invoice, $qrPng, $version, $preview, $this->logo($document));
		return $this->renderer->render($html, new PdfOptions(
			title: ($document->isProforma() ? 'Výzva k úhradě ' : 'Faktura ') . ($invoice->number ?? ''),
			subject: $invoice->number ?? '',
			keywords: trim(($invoice->number ?? '') . ' ' . ($invoice->contentHash ?? '')),
			author: $invoice->supplier->party->name,
			watermark: $preview ? 'KONCEPT' : ($document->isProforma() && $document->getStatus() === DocumentStatus::Cancelled ? 'ZRUŠENO' : null),
		));
	}


	/** Vygeneruje a uloží PDF právě vystaveného dokladu (volá IssueInvoice ve své transakci). */
	public function store(Document $document): StoredFile
	{
		$content = $this->render($document);
		$file = new StoredFile(
			$document->getCompany()->getAccountId(),
			$document->getCompany()->getId(),
			FileKind::InvoicePdf,
			self::path($document),
			self::filename($document),
			'application/pdf',
			$content,
		);
		$this->storage->write($file->getPath(), $content);
		$this->files->add($file);
		return $file;
	}


	/**
	 * Nové PDF po úpravě vystaveného nezamčeného dokladu: nový soubor s vlastní cestou (starý zůstává v úložišti,
	 * úložiště se nemaže), název ke stažení zůstává faktura-<číslo>.pdf.
	 */
	public function storeRevision(Document $document): StoredFile
	{
		$content = $this->render($document);
		$file = new StoredFile(
			$document->getCompany()->getAccountId(),
			$document->getCompany()->getId(),
			FileKind::InvoicePdf,
			preg_replace('~\.pdf$~', '-r' . $this->clock->now()->format('YmdHis') . '.pdf', self::path($document)) ?? self::path($document),
			self::filename($document),
			'application/pdf',
			$content,
		);
		$this->storage->write($file->getPath(), $content);
		$this->files->add($file);
		return $file;
	}


	/** Obsah PDF vystaveného dokladu k příloze e-mailu (chybějící soubor se doplní ze snapshotu). */
	public function content(Document $document): PdfFile
	{
		return $this->archived($document);
	}


	/** Archivované PDF; chybí-li soubor, vygeneruje se znovu ze snapshotu a uloží na stejné místo. */
	public function archived(Document $document): PdfFile
	{
		$file = $document->getPdfFile();
		// zrušená výzva: razítko ZRUŠENO bez zásahu do archivovaného souboru (zámek dokladu, ADR 0006)
		if ($document->isDraft() || $file === null || ($document->isProforma() && $document->getStatus() === DocumentStatus::Cancelled)) {
			return new PdfFile(self::filename($document), $this->render($document, preview: $document->isDraft()), preview: $document->isDraft());
		}
		$content = $this->storage->read($file->getPath());
		if ($content === null) {
			$content = $this->regenerate($document);
		}
		return new PdfFile($file->getFilename(), $content, preview: false);
	}


	/** Znovu vytvoří PDF ze snapshotu (pdf:regenerate) a přepíše soubor na uložené cestě. */
	public function regenerate(Document $document): string
	{
		$file = $document->getPdfFile() ?? throw new \LogicException('Doklad nemá archivované PDF.');
		$content = $this->render($document);
		$this->storage->write($file->getPath(), $content);
		return $content;
	}


	public function isMissing(Document $document): bool
	{
		$file = $document->getPdfFile();
		return $file !== null && !$this->storage->exists($file->getPath());
	}


	/**
	 * Název souboru (Content-Disposition, příloha e-mailu): číslo importovaného dokladu může obsahovat cokoli
	 * (lomítka, uvozovky, diakritiku, řídicí znaky), proto jen [A-Za-z0-9._-], ostatní → „-“.
	 */
	public static function filename(Document $document): string
	{
		$prefix = $document->isProforma() ? 'vyzva-k-uhrade-' : 'faktura-';
		return $prefix . self::safeName($document->getNumber() ?? 'koncept-' . $document->getId(), (string) $document->getId()) . '.pdf';
	}


	public static function safeName(string $value, string $fallback): string
	{
		$safe = trim((string) preg_replace('~[^A-Za-z0-9._-]+~', '-', Strings::toAscii($value)), '-.');
		return $safe !== '' ? substr($safe, 0, 100) : $fallback;
	}


	/**
	 * Logo do hlavičky: vystavený doklad svůj snapshot (logo a velikost v okamžiku vystavení – shodná regenerace PDF), koncept
	 * aktuální logo firmy. Chybí-li soubor v úložišti, PDF je bez loga.
	 */
	private function logo(Document $document): ?Logo
	{
		$file = $document->isDraft() ? $document->getCompany()->getLogo() : $document->getSupplierLogo();
		if ($file === null) {
			return null;
		}
		$content = $this->storage->read($file->getPath());
		$size = $document->isDraft() ? $document->getCompany()->getLogoSize() : $document->getSupplierLogoSize();
		return $content === null ? null : new Logo($content, $file->getMime(), $size->maxWidth(), $size->maxHeight());
	}


	private static function path(Document $document): string
	{
		return sprintf(
			'%d/%d/invoices/%s/%s',
			$document->getCompany()->getAccountId(),
			$document->getCompany()->getId(),
			$document->getIssueDate()->format('Y'),
			self::filename($document),
		);
	}
}
