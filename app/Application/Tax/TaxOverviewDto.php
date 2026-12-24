<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/**
 * Daňový přehled firmy za rok podle právní formy. Fyzická osoba (OSVČ): příjmy po měsících, obrat, profil, výsledek
 * s rozpisem (jen s uloženým profilem), limity a stav roku. Právnická osoba: fakturované výnosy po měsících,
 * uhrazeno a limity – profil, výsledek a snapshot jsou vždy null (daň a náklady zpracovává účetní).
 * Orientační výpočet – nenahrazuje daňové přiznání, účetnictví ani přehledy pro ČSSZ a ZP.
 */
final readonly class TaxOverviewDto extends Dto
{
	/**
	 * @param list<MonthIncomeDto> $incomeByMonth
	 * @param list<MonthRevenueDto> $revenueByMonth
	 * @param list<TaxLimitDto> $limits
	 */
	public function __construct(
		public int $year,
		/** právní forma firmy: individual (OSVČ) | legal_entity */
		public string $legalForm,
		/** stav k datu (u uzavřeného roku 31. 12.) */
		public string $asOf,
		/** počet započítaných měsíců m */
		public int $months,
		public bool $closed,
		public bool $projection,
		public string $currency,
		/** přijaté platby do data asOf (OSVČ: příjmy § 7; právnická osoba: uhrazeno) */
		public string $income,
		/** obrat pro DPH = fakturované výnosy (vystavené faktury podle data plnění) */
		public string $turnover,
		public bool $vatPayer,
		#[ListOf(MonthIncomeDto::class)]
		public array $incomeByMonth,
		#[ListOf(MonthRevenueDto::class)]
		public array $revenueByMonth,
		public ?TaxYearProfileDto $profile,
		public ?TaxYearResultDto $result,
		#[ListOf(TaxLimitDto::class)]
		public array $limits,
		public ?SnapshotInfoDto $snapshot,
		public ?MissingParameterDto $missingParameter,
		/**
		 * skutečné daňové výdaje za rok do data přehledu (peněžní deník) – jen informace; výpočet daně počítá
		 * s paušálem. null = nejde spočítat (chybí kurz).
		 */
		public ?string $actualExpenses = null,
	) {
	}
}
