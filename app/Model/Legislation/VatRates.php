<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use App\Model\Company\LegalForm;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;


/**
 * Sazby DPH v čase z legislativních parametrů (config/legislation/cz/vat.neon, klíče vat.rate.*) a další
 * parametry DPH k datu. Doklad smí mít jen sazbu platnou k DUZP. Sazby DPH jsou
 * stejné pro všechny právní formy.
 */
final class VatRates
{
	public const array Kinds = ['standard', 'reduced', 'reduced_first', 'reduced_second', 'zero'];


	public function __construct(
		private readonly LegislationRepository $legislation,
	) {
	}


	/** @return list<VatRate> sazby platné k datu, od nejvyšší */
	public function at(\DateTimeImmutable $day): array
	{
		$rates = [];
		foreach (self::Kinds as $kind) {
			try {
				$value = $this->legislation->get('vat.rate.' . $kind, $day, LegalForm::Individual);
			} catch (MissingLegislation) {
				continue;
			}
			$rates[] = self::rate($kind, $value);
		}
		usort($rates, static fn(VatRate $a, VatRate $b): int => (int) $b->rate <=> (int) $a->rate);
		return $rates;
	}


	public function isValidAt(string|BigDecimal $rate, \DateTimeImmutable $day): bool
	{
		$normalized = self::normalize($rate);
		foreach ($this->at($day) as $valid) {
			if ($valid->rate === $normalized) {
				return true;
			}
		}
		return false;
	}


	/** @return list<VatRate> všechny sazby v historii (nejdřív platné dnes), bez nahrazených záznamů */
	public function all(): array
	{
		$rates = [];
		foreach ($this->legislation->all() as $value) {
			$kind = str_starts_with($value->key, 'vat.rate.') ? substr($value->key, 9) : null;
			if ($kind !== null && !$value->superseded && $value->appliesTo(LegalForm::Individual)) {
				$rates[] = self::rate($kind, $value);
			}
		}
		usort($rates, static fn(VatRate $a, VatRate $b): int => [$a->validTo === null ? 0 : 1, -(int) $a->rate] <=> [$b->validTo === null ? 0 : 1, -(int) $b->rate]);
		return $rates;
	}


	/** @return list<string> všechny sazby, které kdy platily („21“, „12“, „0“, „15“, „10“) */
	public function allRates(): array
	{
		return array_values(array_unique(array_map(static fn(VatRate $r): string => $r->rate, $this->all())));
	}


	/** číselný parametr DPH k datu (vat.invoice_deadline_days, vat.kh_item_threshold …) */
	public function parameter(string $key, \DateTimeImmutable $day): BigDecimal
	{
		return $this->legislation->get($key, $day, LegalForm::Individual)->decimal();
	}


	/** „21.00“ / 21 / „21“ → „21“ */
	public static function normalize(string|BigDecimal $rate): string
	{
		return (string) BigDecimal::of((string) $rate)->toScale(0, RoundingMode::Unnecessary);
	}


	private static function rate(string $kind, LegalValue $value): VatRate
	{
		return new VatRate($kind, self::normalize($value->decimal()), $value->validFrom, $value->validTo, $value->legalRef);
	}
}
