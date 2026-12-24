<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use App\Model\Company\LegalForm;


/**
 * Všechny parametry potřebné pro výpočet roku načtené najednou: roční hodnoty k datu „stav k“ (31. 12. u uzavřeného
 * roku), měsíční minima pojistného k 1. dni každého počítaného měsíce (změna v polovině roku se tak projeví).
 * Sada klíčů závisí na právní formě: fyzická osoba (výpočet daně a pojistného OSVČ), právnická osoba (limity
 * a informační parametry), DPH oběma.
 */
final class LegislationSnapshot
{
	/** roční parametry výpočtu a limitů fyzické osoby (OSVČ) */
	public const array IndividualKeys = [
		'avg_wage', 'min_wage', 'tax_rate_basic', 'tax_rate_high', 'tax_high_threshold', 'flat_expense.trade_60',
		'credit.taxpayer', 'credit.child_1', 'credit.child_2', 'credit.child_3', 'child_bonus_min_income',
		'deduction.mortgage', 'deduction.retirement', 'deduction.retirement_dps_threshold',
		'social.base_share', 'social.rate', 'social.max_base', 'social.side_threshold',
		'health.base_share', 'health.rate',
		'rounding.tax_base', 'rounding.tax', 'rounding.social', 'rounding.health',
	];

	/** roční parametry právnické osoby (limity účetní jednotky a informace) */
	public const array EntityKeys = [
		'corporate.tax_rate', 'corporate.dividend_withholding_rate', 'corporate.advance', 'corporate.return_deadline_months',
		'accounting.micro', 'accounting.small',
	];

	/** roční parametry sdílené oběma formami */
	public const array SharedKeys = [
		'vat.turnover_limit', 'vat.turnover_limit_immediate', 'vat.quarterly_turnover_limit', 'vat.invoice_deadline_days',
		'vat.kh_item_threshold', 'vat.identified_goods_limit',
	];

	/** parametry brané po měsících (k 1. dni měsíce) – jen fyzická osoba */
	public const array MonthlyKeys = ['social.min_base_main', 'social.min_base_side', 'health.min_base_main'];

	/** @var array<string, true> klíče skutečně použité výpočtem (pro rozpis a otisk) */
	private array $used = [];


	/**
	 * @param array<string, LegalValue> $annual
	 * @param array<string, array<int, LegalValue>> $monthly klíč → měsíc (1–12) → hodnota
	 */
	private function __construct(
		public readonly int $year,
		public readonly \DateTimeImmutable $at,
		public readonly LegalForm $legalForm,
		private readonly array $annual,
		private readonly array $monthly,
	) {
	}


	/**
	 * @param int $months počet měsíců od ledna, pro které se berou měsíční minima
	 * @throws MissingLegislation
	 */
	public static function load(LegislationRepository $repository, int $year, \DateTimeImmutable $at, LegalForm $form, int $months = 12): self
	{
		$annual = [];
		foreach (self::annualKeys($form) as $key) {
			$annual[$key] = $repository->get($key, $at, $form);
		}
		$monthly = [];
		foreach (self::monthlyKeys($form) as $key) {
			for ($month = 1; $month <= $months; $month++) {
				$monthly[$key][$month] = $repository->get($key, new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)), $form);
			}
		}
		return new self($year, $at, $form, $annual, $monthly);
	}


	/** @return list<string> roční klíče právní formy */
	public static function annualKeys(LegalForm $form): array
	{
		return [...($form === LegalForm::Individual ? self::IndividualKeys : self::EntityKeys), ...self::SharedKeys];
	}


	/** @return list<string> měsíční klíče právní formy */
	public static function monthlyKeys(LegalForm $form): array
	{
		return $form === LegalForm::Individual ? self::MonthlyKeys : [];
	}


	public function get(string $key): LegalValue
	{
		$value = $this->annual[$key] ?? throw new MissingLegislation($key, $this->at);
		$this->used[$key] = true;
		return $value;
	}


	public function monthly(string $key, int $month): LegalValue
	{
		$value = $this->monthly[$key][$month] ?? throw new MissingLegislation($key, new \DateTimeImmutable(sprintf('%04d-%02d-01', $this->year, $month)));
		$this->used[$key] = true;
		return $value;
	}


	/** @return list<LegalValue> použité záznamy (měsíční parametr každým odlišným záznamem jednou) */
	public function usedValues(): array
	{
		$values = [];
		foreach (array_keys($this->used) as $key) {
			foreach (isset($this->annual[$key]) ? [$this->annual[$key]] : ($this->monthly[$key] ?? []) as $value) {
				$values[$value->identity()] = $value;
			}
		}
		ksort($values);
		return array_values($values);
	}


	/** @return list<LegalValue> všechny načtené záznamy */
	public function allValues(): array
	{
		$values = [];
		foreach ([...array_values($this->annual), ...array_merge(...array_values(array_map(array_values(...), $this->monthly)))] as $value) {
			$values[$value->identity()] = $value;
		}
		ksort($values);
		return array_values($values);
	}


	/**
	 * Otisk použitých záznamů a strategií – změní se, kdykoli se změní hodnota, platnost nebo pravidlo výpočtu.
	 * @param list<string> $strategies
	 */
	public function fingerprint(array $strategies): string
	{
		$data = array_map(static fn(LegalValue $v): array => [$v->identity(), $v->value, $v->validFrom->format('Y-m-d'), $v->validTo?->format('Y-m-d')], $this->usedValues());
		return hash('sha256', (string) json_encode([$data, $strategies], JSON_THROW_ON_ERROR));
	}
}
