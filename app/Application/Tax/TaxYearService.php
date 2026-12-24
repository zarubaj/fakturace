<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Finance\CashJournalService;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Company\LegalForm;
use App\Model\Legislation\LegislationRepository;
use App\Model\Legislation\LegislationSnapshot;
use App\Model\Legislation\MissingLegislation;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Tax\Amounts;
use App\Model\Tax\IncomeSource;
use App\Model\Tax\LimitEvaluator;
use App\Model\Tax\LimitResult;
use App\Model\Tax\OtherIncome;
use App\Model\Tax\TaxYearCalculator;
use App\Model\Tax\TaxYearInput;
use App\Model\Tax\TaxYearProfile;
use App\Model\Tax\TaxYearRepository;
use App\Model\Tax\TaxYearResult;
use App\Model\Tax\TaxYearSnapshot;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Sestavení Daňového přehledu pro use cases: období (stav k, m měsíců, uzavřený rok), příjmy a obrat,
 * vstup z profilu, legislativa k datu, výpočet, limity a snapshot uzavřeného roku. Podle právní formy firmy:
 * výpočet daně a pojistného jen fyzická osoba (OSVČ), právnická osoba jen výnosy a limity.
 */
final class TaxYearService
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly TaxYearRepository $taxYears,
		private readonly IncomeSource $incomes,
		private readonly LegislationRepository $legislation,
		private readonly TaxYearCalculator $calculator,
		private readonly LimitEvaluator $limits,
		private readonly Transaction $transaction,
		private readonly Clock $clock,
		private readonly CashJournalService $journal,
	) {
	}


	public function company(TenantContext $ctx): Company
	{
		return $this->companies->get($ctx->accountId, $ctx->companyId());
	}


	/** @throws ValidationFailed rok v budoucnosti nebo mimo rozsah */
	public function assertYear(int $year): void
	{
		if ($year < 2000 || $year > $this->currentYear()) {
			throw ValidationFailed::field('year', 'tax.year_range', ['max' => $this->currentYear()]);
		}
	}


	public function currentYear(): int
	{
		return (int) $this->clock->today()->format('Y');
	}


	/** @throws DomainError profil a výpočet daně má jen fyzická osoba */
	public function assertIndividual(Company $company): void
	{
		if ($company->getLegalForm() !== LegalForm::Individual) {
			throw new DomainError('tax.not_for_legal_form');
		}
	}


	public function isClosed(int $year): bool
	{
		return $year < $this->currentYear();
	}


	/**
	 * Daňový přehled roku. U uzavřeného roku s profilem se výsledek čte ze snapshotu (při prvním zobrazení vznikne).
	 * @throws ValidationFailed
	 */
	public function overview(TenantContext $ctx, int $year, ?string $asOf = null, bool $projection = false): TaxOverviewDto
	{
		$this->assertYear($year);
		$company = $this->company($ctx);
		$closed = $this->isClosed($year);
		$asOfDate = $this->asOfDate($year, $closed, $asOf);
		$months = $closed ? 12 : (int) $asOfDate->format('n');
		$projection = $projection && !$closed;

		$byMonth = $this->incomes->paymentsByMonth($company->getId(), self::yearStart($year), $asOfDate);
		$income = Amounts::sum(array_values($byMonth));
		$revenueByMonth = $this->incomes->revenueByMonth($company->getId(), self::yearStart($year), $asOfDate);
		$turnover = Amounts::sum(array_values($revenueByMonth));
		$revenueDtos = [];
		foreach ($revenueByMonth as $month => $amount) {
			$revenueDtos[] = new MonthRevenueDto($month, Formats::amount($amount), $month <= $months);
		}
		if ($company->getLegalForm() === LegalForm::LegalEntity) {
			return $this->entityOverview($company, $year, $asOfDate, $months, $closed, $projection, $byMonth, $income, $turnover, $revenueDtos);
		}
		$profile = $this->taxYears->findProfile($company->getId(), $year);
		$input = $profile?->toInput($months, $income) ?? new TaxYearInput($year, $months, $income);
		if ($projection) {
			$input = self::projected($input);
		}

		$result = null;
		$limits = [];
		$missing = null;
		$snapshotInfo = null;
		$resultDto = null;
		try {
			$result = $this->calculate($input, $projection ? self::yearEnd($year) : $asOfDate);
			$limits = $this->limits->evaluate($input, $result, $this->parameters($input, $projection ? self::yearEnd($year) : $asOfDate), $turnover, $company->vatStatusAt($asOfDate));
		} catch (MissingLegislation $e) {
			$missing = new MissingParameterDto($e->key, $e->at->format('Y-m-d'));
		}

		if ($profile !== null && $result !== null) {
			$resultDto = TaxYearResultDto::fromArray($result->toArray());
			if ($closed) {
				$snapshot = $this->taxYears->latestSnapshot($profile)
					?? $this->transaction->run(fn(): TaxYearSnapshot => $this->createSnapshot($ctx, $profile, $input, $result));
				$resultDto = TaxYearResultDto::fromArray($snapshot->getResult());
				$snapshotInfo = $this->snapshotInfo($profile, $snapshot, $result);
			}
		}

		$activity = $input->activity();
		$monthDtos = [];
		foreach ($byMonth as $month => $amount) {
			$monthDtos[] = new MonthIncomeDto($month, Formats::amount($amount), $activity->at($month)->value, $month <= $months);
		}
		return new TaxOverviewDto(
			$year, LegalForm::Individual->value, (string) Formats::date($asOfDate), $months, $closed, $projection, 'CZK',
			Formats::amount($income), Formats::amount($turnover), $company->vatStatusAt($asOfDate)->isPayer(), $monthDtos, $revenueDtos,
			$profile !== null ? TaxYearProfileDto::from($profile) : null,
			$resultDto,
			array_map(static fn(LimitResult $l): TaxLimitDto => TaxLimitDto::from($l), $limits),
			$snapshotInfo,
			$missing,
			$this->actualExpenses($company->getId(), $year, $asOfDate),
		);
	}


	/**
	 * Přehled právnické osoby: fakturované výnosy (podle data plnění), uhrazeno (platby) a limity DPH a účetní
	 * jednotky. Žádný profil, výpočet ani snapshot; odhad za celý rok = výnosy / m × 12.
	 * @param array<int, Money> $paymentsByMonth
	 * @param list<MonthRevenueDto> $revenueByMonth
	 */
	private function entityOverview(Company $company, int $year, \DateTimeImmutable $asOf, int $months, bool $closed, bool $projection,
		array $paymentsByMonth, Money $income, Money $revenue, array $revenueByMonth): TaxOverviewDto
	{
		$limits = [];
		$missing = null;
		$tracked = $projection ? $revenue->multipliedBy(12)->dividedBy($months, RoundingMode::HalfUp) : $revenue;
		try {
			$parameters = LegislationSnapshot::load($this->legislation, $year, $projection ? self::yearEnd($year) : $asOf, LegalForm::LegalEntity);
			$limits = $this->limits->evaluateEntity($parameters, $tracked, $company->vatStatusAt($asOf));
		} catch (MissingLegislation $e) {
			$missing = new MissingParameterDto($e->key, $e->at->format('Y-m-d'));
		}
		$monthDtos = [];
		foreach ($paymentsByMonth as $month => $amount) {
			$monthDtos[] = new MonthIncomeDto($month, Formats::amount($amount), 'main', $month <= $months);
		}
		return new TaxOverviewDto(
			$year, LegalForm::LegalEntity->value, (string) Formats::date($asOf), $months, $closed, $projection, 'CZK',
			Formats::amount($income), Formats::amount($revenue), $company->vatStatusAt($asOf)->isPayer(), $monthDtos, $revenueByMonth,
			null, null,
			array_map(static fn(LimitResult $l): TaxLimitDto => TaxLimitDto::from($l), $limits),
			null, $missing, null,
		);
	}


	private function actualExpenses(int $companyId, int $year, \DateTimeImmutable $asOf): ?string
	{
		try {
			return $this->journal->build($companyId, self::yearStart($year), $asOf)->totals->expenseTaxable;
		} catch (DomainError) {
			return null;
		}
	}


	/**
	 * Aktuální výpočet uzavřeného roku pro profil (oprava profilu, přepočet podle aktuálních parametrů).
	 * @return array{TaxYearInput, TaxYearResult}
	 * @throws MissingLegislation
	 */
	public function calculateClosed(TaxYearProfile $profile): array
	{
		$year = $profile->getYear();
		$byMonth = $this->incomes->paymentsByMonth($profile->getCompany()->getId(), self::yearStart($year), self::yearEnd($year));
		$input = $profile->toInput(12, Amounts::sum(array_values($byMonth)));
		return [$input, $this->calculate($input, self::yearEnd($year))];
	}


	public function createSnapshot(TenantContext $ctx, TaxYearProfile $profile, TaxYearInput $input, TaxYearResult $result): TaxYearSnapshot
	{
		$snapshot = new TaxYearSnapshot($profile, self::yearEnd($profile->getYear()), true, $input, $result, $this->clock->now(),
			$ctx->userId !== null ? $this->accounts->getUser($ctx->userId) : null);
		$this->taxYears->add($snapshot);
		return $snapshot;
	}


	/** @throws MissingLegislation */
	private function calculate(TaxYearInput $input, \DateTimeImmutable $at): TaxYearResult
	{
		return $this->calculator->calculate($input, $this->parameters($input, $at));
	}


	/** @throws MissingLegislation */
	private function parameters(TaxYearInput $input, \DateTimeImmutable $at): LegislationSnapshot
	{
		return LegislationSnapshot::load($this->legislation, $input->year, $at, LegalForm::Individual, $input->months);
	}


	private function snapshotInfo(TaxYearProfile $profile, TaxYearSnapshot $snapshot, TaxYearResult $current): SnapshotInfoDto
	{
		$stored = Money::of((string) ($snapshot->getResult()['netIncome'] ?? '0'), 'CZK');
		$outdated = $snapshot->getRulesFingerprint() !== $current->rulesFingerprint || !$stored->isEqualTo($current->netIncome);
		return new SnapshotInfoDto(
			$snapshot->getId(), (string) Formats::dateTime($snapshot->getCreatedAt()), $snapshot->getRulesFingerprint(), $outdated,
			Formats::amount($current->netIncome), Formats::amount($current->netIncome->minus($stored)), count($this->taxYears->snapshots($profile)),
		);
	}


	/** @throws ValidationFailed */
	private function asOfDate(int $year, bool $closed, ?string $asOf): \DateTimeImmutable
	{
		if ($closed) {
			return self::yearEnd($year);
		}
		$today = $this->clock->today();
		if ($asOf === null) {
			return $today;
		}
		$date = Formats::parseDate($asOf, 'asOf');
		if ((int) $date->format('Y') !== $year || $date > $today) {
			throw ValidationFailed::field('asOf', 'tax.as_of_range', ['year' => $year]);
		}
		return $date;
	}


	/** Odhad za celý rok: příjmy / m × 12, ostatní příjmy „k datu“ obdobně, ostatní roční hodnoty celé. */
	private static function projected(TaxYearInput $in): TaxYearInput
	{
		$scale = static fn(Money $m): Money => $m->multipliedBy(12)->dividedBy($in->months, RoundingMode::HalfUp);
		$others = array_map(static fn(OtherIncome $o): OtherIncome => $o->actualToDate
			? new OtherIncome($o->kind, $o->label, $scale($o->income), $scale($o->expenses), $scale($o->withheldTax))
			: $o, $in->otherIncomes);
		return new TaxYearInput($in->year, 12, $scale($in->income), $in->expenseMethod, $in->applyTaxpayerCredit, $in->childrenCount,
			$others, $in->mortgageInterest, $in->mortgageContractBefore2021, $in->retirementDps, $in->retirementDipLife, $in->activity);
	}


	public static function yearStart(int $year): \DateTimeImmutable
	{
		return new \DateTimeImmutable(sprintf('%04d-01-01', $year), new \DateTimeZone('Europe/Prague'));
	}


	public static function yearEnd(int $year): \DateTimeImmutable
	{
		return new \DateTimeImmutable(sprintf('%04d-12-31', $year), new \DateTimeZone('Europe/Prague'));
	}
}
