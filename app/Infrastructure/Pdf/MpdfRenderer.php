<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Application\Pdf\PdfOptions;
use App\Application\Pdf\PdfRenderer;
use Mpdf\Container\SimpleContainer;
use Mpdf\File\LocalContentLoaderInterface;
use Mpdf\Http\ClientInterface;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Nette\Utils\FileSystem;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;


/**
 * mPDF (GPL-2.0): A4, okraje 15 mm, DejaVu Sans (česká diakritika), patička s číslem stránky.
 * Šablony vkládají obrázky jen jako data URI (logo, QR) – mPDF proto nesmí nic stahovat ani číst ze serveru
 * (<img src="http://…"> / cesta k souboru v uživatelském textu = SSRF / vložení cizího souboru).
 */
final class MpdfRenderer implements PdfRenderer
{
	public function __construct(
		private readonly string $tempDir,
	) {
	}


	public function render(string $html, PdfOptions $options): string
	{
		FileSystem::createDir($this->tempDir);
		$mpdf = new Mpdf([
			'tempDir' => $this->tempDir,
			'format' => $options->landscape ? 'A4-L' : 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 18,
			'margin_footer' => 8,
			'default_font' => 'dejavusans',
			'mode' => 'utf-8',
			'whitelistStreamWrappers' => [],
		], self::noExternalResources());
		$mpdf->SetTitle($options->title);
		$mpdf->SetSubject($options->subject);
		$mpdf->SetKeywords($options->keywords);
		$mpdf->SetAuthor($options->author);
		$mpdf->SetCreator('Fakturace');
		// patička je HTML: text escapovat, | (oddělovač sloupců) a { } (zástupné symboly mPDF) odstranit
		$footer = htmlspecialchars(strtr($options->footerText, ['|' => ' ', '{' => '(', '}' => ')']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$mpdf->SetFooter(($footer !== '' ? $footer . '||' : '||') . '{PAGENO} / {nbpg}');
		if ($options->watermark !== null) {
			$mpdf->SetWatermarkText($options->watermark, 0.12);
			$mpdf->showWatermarkText = true;
		}
		$mpdf->WriteHTML($html);
		return $mpdf->Output('', Destination::STRING_RETURN);
	}


	/** HTTP klient a čtení lokálních souborů pro obrázky a styly v HTML – vše odmítnuto */
	private static function noExternalResources(): SimpleContainer
	{
		return new SimpleContainer([
			'httpClient' => new class implements ClientInterface {
				public function sendRequest(RequestInterface $request): Response
				{
					return new Response(403);
				}
			},
			'localContentLoader' => new class implements LocalContentLoaderInterface {
				/** @param string $path */
				public function load($path): ?string
				{
					return null;
				}
			},
		]);
	}
}
