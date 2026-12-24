<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Dto;


/**
 * Vykreslená šablona (náhled nebo obsah k odeslání). HTML odkazuje na vložené obrázky přes cid: (QR platba);
 * pro zobrazení v prohlížeči je nahradí data URI (bodyHtmlInline), e-mail je pošle jako multipart/related.
 */
final readonly class RenderedMailDto extends Dto
{
	/** @param array<string, string> $inlineImages contentId → PNG (binárně) */
	public function __construct(
		public string $subject,
		public string $bodyHtml,
		public string $bodyText,
		public array $inlineImages = [],
	) {
	}


	/** HTML s obrázky jako data URI (náhled v aplikaci, otisk v historii odeslání) */
	public function bodyHtmlInline(): string
	{
		$html = $this->bodyHtml;
		foreach ($this->inlineImages as $cid => $png) {
			$html = str_replace('cid:' . $cid, 'data:image/png;base64,' . base64_encode($png), $html);
		}
		return $html;
	}


	/** @return list<MailAttachment> vložené obrázky jako přílohy s Content-ID */
	public function inlineAttachments(): array
	{
		$out = [];
		foreach ($this->inlineImages as $cid => $png) {
			$out[] = new MailAttachment($cid . '.png', $png, 'image/png', $cid);
		}
		return $out;
	}


	/** @return array<string, mixed> bez binárních obrázků (REST/MCP vrací HTML s data URI) */
	public function toArray(): array
	{
		return ['subject' => $this->subject, 'bodyHtml' => $this->bodyHtmlInline(), 'bodyText' => $this->bodyText];
	}
}
