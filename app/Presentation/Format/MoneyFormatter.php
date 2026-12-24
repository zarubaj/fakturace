<?php

declare(strict_types=1);

namespace App\Presentation\Format;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Nette\Localization\Translator;


/**
 * Částky pro UI a PDF: české formátování (nezlomitelná mezera jako oddělovač tisíců, desetinná čárka,
 * „Kč“ za částkou, ostatní měny ISO kód) – vzor přes translátor (`ui.money.<měna>`).
 */
final class MoneyFormatter
{
	public const string Nbsp = "\u{00A0}";


	public function __construct(
		private readonly Translator $translator,
	) {
	}


	/** @param int<0, max> $scale */
	public function format(string $amount, string $currency, int $scale = 2): string
	{
		$number = self::number($amount, $scale);
		$key = 'ui.money.' . $currency;
		$pattern = (string) $this->translator->translate($key, ['amount' => $number, 'currency' => $currency]);
		return $pattern === $key
			? $number . self::Nbsp . $currency
			: $pattern;
	}


	/**
	 * „1 234,50“
	 * @param int<0, max> $scale
	 */
	public static function number(string $amount, int $scale = 2): string
	{
		$value = BigDecimal::of($amount)->toScale($scale, RoundingMode::HalfUp);
		$negative = $value->isNegative();
		[$int, $dec] = array_pad(explode('.', (string) $value->abs()), 2, '');
		$int = (string) preg_replace('~\B(?=(\d{3})+(?!\d))~', self::Nbsp, $int);
		return ($negative ? '−' : '') . $int . ($dec !== '' ? ',' . $dec : '');
	}


	/** @return 0|2 desetinná místa (0 u celých částek) */
	public static function scaleOf(string $amount): int
	{
		$value = BigDecimal::of($amount);
		return $value->isEqualTo($value->toScale(0, RoundingMode::Down)) ? 0 : 2;
	}


	/**
	 * procenta: sazba („0.292“ → „29,2 %“) nebo už procentní hodnota („85.4“ → „85,4 %“)
	 */
	public static function percent(?string $value, bool $isRate = false): string
	{
		if ($value === null) {
			return '';
		}
		$number = BigDecimal::of($value);
		if ($isRate) {
			$number = $number->multipliedBy(100);
		}
		return str_replace('.', ',', (string) $number->strippedOfTrailingZeros()) . self::Nbsp . '%';
	}


	/** množství: bez koncových nul, desetinná čárka („1,5“) */
	public static function quantity(string $quantity): string
	{
		$value = (string) BigDecimal::of($quantity)->strippedOfTrailingZeros();
		return str_replace('.', ',', $value);
	}
}
