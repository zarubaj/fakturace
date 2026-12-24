<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Shared\Clock;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;


/** Příjmy a výdaje podle kategorií a měsíců (z peněžního deníku – stejná pravidla rozpočítání úhrad). */
final class IncomeExpenseStatsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly CashJournalService $journal,
		private readonly FinanceCategoryRepository $categories,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input FinanceInputs::stats() */
	public function handle(TenantContext $ctx, array $input = []): IncomeExpenseStatsDto
	{
		$ctx->requireScope('expenses:read');
		$v = InputValidator::validate(FinanceInputs::stats(), $input);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$year = (int) ($v['year'] ?? $this->clock->today()->format('Y'));
		$month = isset($v['month']) ? (int) $v['month'] : null;
		$from = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month ?? 1));
		$to = $month !== null ? $from->modify('last day of this month') : new \DateTimeImmutable("$year-12-31");
		$journal = $this->journal->build($company->getId(), $from, $to);

		$colors = [];
		foreach ($this->categories->list($company->getId()) as $category) {
			$colors[$category->getId()] = $category->getColor();
		}
		/** @var array<string, array{line: array<string, mixed>, amount: BigDecimal}> $lines */
		$lines = [];
		$directionTotals = ['income' => BigDecimal::zero(), 'expense' => BigDecimal::zero()];
		$months = [];
		for ($m = 1; $m <= 12; $m++) {
			$months[$m] = ['income' => BigDecimal::zero(), 'expense' => BigDecimal::zero(), 'taxableIncome' => BigDecimal::zero(), 'taxableExpense' => BigDecimal::zero()];
		}
		foreach ($journal->rows as $row) {
			if ($row->kind === 'uncategorized' || $row->taxTreatment === 'transfer') {
				continue;
			}
			$amount = BigDecimal::of($row->amount);
			$key = $row->direction . '|' . ($row->categoryId ?? 'none') . '|' . $row->taxTreatment;
			$lines[$key] ??= ['line' => [
				'categoryId' => $row->categoryId, 'name' => $row->categoryName, 'groupName' => $row->groupName, 'direction' => $row->direction,
				'taxTreatment' => (string) $row->taxTreatment, 'color' => $row->categoryId !== null ? ($colors[$row->categoryId] ?? null) : null,
			], 'amount' => BigDecimal::zero()];
			$lines[$key]['amount'] = $lines[$key]['amount']->plus($amount);
			$directionTotals[$row->direction] = $directionTotals[$row->direction]->plus($amount);
			$m = (int) substr($row->date, 5, 2);
			$months[$m][$row->direction] = $months[$m][$row->direction]->plus($amount);
			if ($row->taxTreatment === 'taxable') {
				$field = $row->direction === 'income' ? 'taxableIncome' : 'taxableExpense';
				$months[$m][$field] = $months[$m][$field]->plus($amount);
			}
		}
		uasort($lines, static fn(array $a, array $b) => [$a['line']['direction'], $b['amount']] <=> [$b['line']['direction'], $a['amount']]);
		$categories = [];
		foreach ($lines as $l) {
			$total = $directionTotals[$l['line']['direction']];
			$categories[] = new StatsLineDto(
				$l['line']['categoryId'], $l['line']['name'] ?? '', $l['line']['groupName'], $l['line']['direction'], $l['line']['taxTreatment'],
				$l['line']['color'], (string) $l['amount']->toScale(2),
				$total->isZero() ? '0.0' : (string) $l['amount']->multipliedBy(100)->dividedBy($total, 1, RoundingMode::HalfUp),
			);
		}
		$s = static fn(BigDecimal $v): string => (string) $v->toScale(2);
		$monthDtos = [];
		foreach ($months as $m => $values) {
			$monthDtos[] = new MonthStatsDto($m, $s($values['income']), $s($values['expense']), $s($values['taxableIncome']), $s($values['taxableExpense']));
		}
		return new IncomeExpenseStatsDto($year, $month, $journal->totals, $categories, $monthDtos);
	}
}
