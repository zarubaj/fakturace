<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Legislation\VatRates;
use App\Model\Shared\DomainError;
use App\Model\Shared\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Jediné místo výpočtu částek dokladu; UI, API ani PDF
 * nepočítají samy.
 *
 * - řádek = jednotková cena × množství, HALF_UP na haléře,
 * - bez DPH (neplátce, režimy mimo DPH): daň 0, souhrn prázdný,
 * - s DPH: sazba na položce (null = mimo DPH). Ceny bez DPH: daň = základ × sazba; ceny s DPH (jen přijaté doklady):
 *   daň = částka × sazba / (100 + sazba), základ = rozdíl. Daň řádku HALF_UP na haléře, souhrn po sazbách = součty
 *   řádků; u cizí měny navíc základ a daň v Kč po sazbách kurzem dokladu (HALF_UP z částek v měně),
 * - zaokrouhlení celkové částky podle způsobu úhrady (whole_currency → celé jednotky HALF_UP, rozdíl do korekce
 *   mimo základ daně),
 * - total = subtotal + vat_total + rounding_adjustment.
 */
final class DocumentCalculator
{
	public function __construct(
		private readonly ?VatRates $vatRates = null,
	) {
	}


	/** sazby DPH v čase (doklad doplní základní sazbu k DUZP) */
	public function vatRates(): VatRates
	{
		return $this->vatRates ?? throw new \LogicException('DocumentCalculator bez VatRates – sazby DPH nejsou k dispozici.');
	}


	/**
	 * @param list<ItemData> $items
	 * @param BigDecimal|null $exchangeRate CZK za 1 jednotku – u cizí měny s DPH souhrn i v Kč
	 */
	public function calculate(string $currency, array $items, Rounding $rounding, bool $withVat = false, bool $pricesIncludeVat = false, ?BigDecimal $exchangeRate = null): CalculationResult
	{
		$lines = [];
		$subtotal = Money::zero($currency);
		$vatTotal = Money::zero($currency);
		/** @var array<string, array{BigDecimal, Money, Money}> $summary */
		$summary = [];
		foreach ($items as $item) {
			if ($item->unitPrice->getCurrency()->getCurrencyCode() !== $currency) {
				throw new DomainError('document.item.currency_mismatch', ['currency' => $currency]);
			}
			$amount = $item->unitPrice->multipliedBy($item->quantity, RoundingMode::HalfUp);
			$rate = $withVat ? $item->vatRate : null;
			if ($rate === null) {
				$lines[] = new LineCalculation($amount, null, null, $amount);
				$subtotal = $subtotal->plus($amount);
				continue;
			}
			if ($rate->isNegative()) {
				throw new DomainError('document.item.vat_rate_invalid');
			}
			if ($pricesIncludeVat) {
				$vat = Money::of($amount->getAmount()->multipliedBy($rate)->dividedBy($rate->plus(100), 2, RoundingMode::HalfUp), $currency);
				$base = $amount->minus($vat);
			} else {
				$base = $amount;
				$vat = Money::of($amount->getAmount()->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp), $currency);
			}
			$lines[] = new LineCalculation($base, $rate, $vat, $base->plus($vat));
			$subtotal = $subtotal->plus($base);
			$vatTotal = $vatTotal->plus($vat);
			$key = (string) $rate->toScale(2);
			$summary[$key] = isset($summary[$key])
				? [$rate, $summary[$key][1]->plus($base), $summary[$key][2]->plus($vat)]
				: [$rate, $base, $vat];
		}
		krsort($summary, SORT_NUMERIC);
		$native = $currency !== 'CZK' && $exchangeRate !== null
			? static fn(Money $m): Money => Money::of($m->getAmount()->multipliedBy($exchangeRate)->toScale(2, RoundingMode::HalfUp), 'CZK')
			: null;
		$vatSummary = [];
		$vatTotalNative = $native !== null && $summary !== [] ? Money::zero('CZK') : null;
		foreach ($summary as [$rate, $base, $vat]) {
			$vatNative = $native?->__invoke($vat);
			$vatSummary[] = new VatSummaryLine($rate, $base, $vat, $native?->__invoke($base), $vatNative);
			if ($vatTotalNative !== null) {
				$vatTotalNative = $vatTotalNative->plus($vatNative);
			}
		}
		$beforeRounding = $subtotal->plus($vatTotal);
		$total = match ($rounding) {
			Rounding::None => $beforeRounding,
			Rounding::WholeCurrency => Money::of($beforeRounding->getAmount()->toScale(0, RoundingMode::HalfUp), $currency),
		};
		return new CalculationResult($lines, $subtotal, $vatTotal, $total->minus($beforeRounding), $total, $vatSummary, $vatTotalNative);
	}
}
