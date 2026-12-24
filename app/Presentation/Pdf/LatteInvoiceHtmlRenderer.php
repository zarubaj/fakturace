<?php

declare(strict_types=1);

namespace App\Presentation\Pdf;

use App\Application\Invoice\InvoiceDto;
use App\Application\Pdf\InvoiceHtmlRenderer;
use App\Application\Pdf\Logo;
use App\Presentation\Latte\AppLatteExtension;
use Latte\Engine;
use Latte\Essential\TranslatorExtension;
use Nette\Localization\Translator;


/**
 * HTML faktury pro mPDF ze šablony verze dokladu (Pdf/<verze>/invoice.latte + invoice.css).
 * Staré verze zůstávají v repozitáři, aby regenerace PDF dala shodný dokument.
 */
final class LatteInvoiceHtmlRenderer implements InvoiceHtmlRenderer
{
	public function __construct(
		private readonly Translator $translator,
		private readonly AppLatteExtension $appExtension,
		private readonly string $tempDir,
	) {
	}


	public function render(InvoiceDto $invoice, ?string $qrPng, string $templateVersion, bool $draft, ?Logo $logo = null): string
	{
		if (!preg_match('~^v\d+$~D', $templateVersion)) {
			throw new \InvalidArgumentException("Neplatná verze šablony PDF '$templateVersion'.");
		}
		$dir = __DIR__ . '/' . $templateVersion;
		if (!is_file($dir . '/invoice.latte')) {
			throw new \RuntimeException("Šablona PDF verze '$templateVersion' neexistuje.");
		}
		$latte = new Engine;
		$latte->setTempDirectory($this->tempDir);
		$latte->setStrictTypes();
		$latte->addExtension(new TranslatorExtension($this->translator));
		$latte->addExtension($this->appExtension);
		return $latte->renderToString($dir . '/invoice.latte', [
			'invoice' => $invoice,
			'qr' => $qrPng === null ? null : 'data:image/png;base64,' . base64_encode($qrPng),
			'logo' => $logo === null ? null : 'data:' . $logo->mime . ';base64,' . base64_encode($logo->content),
			'draft' => $draft,
			'css' => file_get_contents($dir . '/invoice.css') . self::logoCss($logo),
		]);
	}


	/** Rámeček loga podle zvolené velikosti (přebíjí styl šablony; velké má stejné rozměry jako šablona). */
	private static function logoCss(?Logo $logo): string
	{
		return $logo === null ? '' : sprintf("\n.logo { max-height: %dmm; max-width: %dmm; }\n", $logo->maxHeight, $logo->maxWidth);
	}
}
