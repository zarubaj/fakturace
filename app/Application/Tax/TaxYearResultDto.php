<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Výsledek výpočtu roku (orientační) – částky v Kč jako řetězce; tax záporná = bonus / přeplatek. */
final readonly class TaxYearResultDto extends Dto
{
	/**
	 * @param list<BreakdownLineDto> $breakdown
	 * @param list<string> $prorated
	 * @param list<string> $strategies
	 * @param list<LegalParameterDto> $parameters
	 */
	public function __construct(
		public int $months,
		public string $income,
		public string $expenses,
		public string $profit,
		public string $otherIncomeBase,
		public string $taxBaseGross,
		public string $deductions,
		public string $taxBase,
		public string $taxBeforeCredits,
		public string $taxpayerCredit,
		public string $childBenefit,
		public string $childCredit,
		public string $childBonus,
		public string $withheldTax,
		public string $tax,
		public bool $socialParticipation,
		public string $socialMinimum,
		public ?string $socialSideThreshold,
		public string $socialBase,
		public string $social,
		public string $healthMinimum,
		public string $healthBase,
		public string $health,
		public string $netIncome,
		public string $netMonthly,
		public ?string $netShare,
		public ?string $burdenShare,
		#[ListOf(BreakdownLineDto::class)]
		public array $breakdown,
		#[ListOf('string')]
		public array $prorated,
		#[ListOf('string')]
		public array $strategies,
		public string $rulesFingerprint,
		#[ListOf(LegalParameterDto::class)]
		public array $parameters,
	) {
	}


	/** @param array<string, mixed> $a TaxYearResult::toArray() – živý výpočet i snapshot uzavřeného roku */
	public static function fromArray(array $a): self
	{
		$s = static fn(string $k): string => (string) ($a[$k] ?? '0.00');
		$n = static fn(string $k): ?string => isset($a[$k]) ? (string) $a[$k] : null;
		/** @var list<string> $prorated */
		$prorated = array_values((array) ($a['prorated'] ?? []));
		/** @var list<string> $strategies */
		$strategies = array_values((array) ($a['strategies'] ?? []));
		return new self(
			(int) ($a['months'] ?? 12), $s('income'), $s('expenses'), $s('profit'), $s('otherIncomeBase'), $s('taxBaseGross'),
			$s('deductions'), $s('taxBase'), $s('taxBeforeCredits'), $s('taxpayerCredit'), $s('childBenefit'), $s('childCredit'),
			$s('childBonus'), $s('withheldTax'), $s('tax'), (bool) ($a['socialParticipation'] ?? false), $s('socialMinimum'),
			$n('socialSideThreshold'), $s('socialBase'), $s('social'), $s('healthMinimum'), $s('healthBase'), $s('health'),
			$s('netIncome'), $s('netMonthly'), $n('netShare'), $n('burdenShare'),
			array_map(static fn(array $l): BreakdownLineDto => BreakdownLineDto::fromArray($l), array_values((array) ($a['breakdown'] ?? []))),
			$prorated, $strategies, (string) ($a['rulesFingerprint'] ?? ''),
			array_map(static fn(array $p): LegalParameterDto => LegalParameterDto::fromArray($p), array_values((array) ($a['parameters'] ?? []))),
		);
	}
}
