<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use App\Application\Upload\UploadFormatDto;
use App\Application\Upload\UploadFormats;
use Nette\Forms\Controls\UploadControl;
use Nette\Localization\Translator;


/**
 * Pole pro nahrání souboru podle formátů, které server přijme (UploadFormats): atribut accept a nápověda
 * se seznamem formátů a poznámkou, které se převedou. Bez Imagicku / GD tak formulář nenabízí HEIC, AVIF ani WebP.
 */
final class UploadField
{
	/**
	 * @param list<UploadFormatDto> $formats
	 * @param string $hintKey překlad s %formats% a %converted%
	 * @param string $convertedKey překlad s %formats% (věta o převodu), použije se jen když se něco převádí
	 */
	public static function configure(UploadControl $control, array $formats, Translator $translator, ?string $hintKey = null, ?string $convertedKey = null): UploadControl
	{
		$control->setHtmlAttribute('accept', UploadFormats::accept($formats));
		if ($hintKey !== null) {
			$converted = array_values(array_filter($formats, static fn(UploadFormatDto $f): bool => $f->convertedTo !== null));
			$note = $converted !== [] && $convertedKey !== null
				? ' ' . $translator->translate($convertedKey, ['formats' => UploadFormats::labels($converted)])
				: '';
			$control->setOption('description', [$hintKey, ['formats' => UploadFormats::labels($formats), 'converted' => $note]]);
		}
		return $control;
	}
}
