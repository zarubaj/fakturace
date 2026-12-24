<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Currency\ExchangeRates;
use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Finance\TaxTreatment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;


/**
 * Sestavení peněžního deníku: úhrady dokladů podle data úhrady (peněžní princip,
 * částka v Kč = native_amount) rozpočítané na kategorie položek poměrně k částkám s DPH, zařazené pohyby bez dokladu
 * podle kategorie, nezařazené pohyby jako „k zařazení“. Sloupce: daňový / nedaňový příjem a výdaj (osobní = nedaňový),
 * průběžná položka (převod). Bez kategorie = daňový. Přepis uznatelnosti přijatého dokladu (tax_deductible) mění
 * daňový ↔ nedaňový.
 */
final class CashJournalService
{
	public function __construct(
		private readonly FinanceReadModel $read,
		private readonly FinanceCategoryRepository $categories,
		private readonly ExchangeRates $rates,
	) {
	}


	public function build(int $companyId, \DateTimeImmutable $from, \DateTimeImmutable $to, ?int $bankAccountId = null, ?int $categoryId = null): CashJournalDto
	{
		$categories = [];
		foreach ($this->categories->list($companyId) as $category) {
			$categories[$category->getId()] = $category;
		}
		$f = $from->format('Y-m-d');
		$t = $to->format('Y-m-d');
		$rows = [];

		$payments = $this->read->payments($companyId, $f, $t, $bankAccountId);
		$weights = $this->read->itemWeights(array_map(static fn(array $p) => $p['documentId'], $payments));
		foreach ($payments as $p) {
			$income = $p['direction'] === 'issued';
			foreach ($this->split(BigDecimal::of($p['nativeAmount']), $weights[$p['documentId']] ?? [['categoryId' => $p['categoryId'], 'amount' => '1']]) as [$catId, $amount]) {
				$category = $catId !== null ? ($categories[$catId] ?? null) : null;
				$treatment = $category?->getTaxTreatment() ?? TaxTreatment::Taxable;
				if (!$income && $p['taxDeductible'] !== null && in_array($treatment, [TaxTreatment::Taxable, TaxTreatment::NonTaxable], true)) {
					$treatment = $p['taxDeductible'] ? TaxTreatment::Taxable : TaxTreatment::NonTaxable;
				}
				$rows[] = $this->row($p['paidOn'], 'payment', $income, $amount, $category, $treatment,
					documentId: $p['documentId'], documentDirection: $p['direction'], documentNumber: $p['number'], supplierNumber: $p['supplierNumber'],
					counterparty: $p['party'], description: $p['description'], bankAccountName: $p['bankAccountName']);
			}
		}

		foreach ($this->read->transactions($companyId, $f, $t, $bankAccountId) as $tx) {
			$amount = BigDecimal::of($tx['amount']);
			if ($tx['currency'] !== 'CZK') {
				$amount = $amount->multipliedBy($this->rates->rate($tx['currency'], new \DateTimeImmutable($tx['bookedOn'])))->toScale(2, RoundingMode::HalfUp);
			}
			$income = $amount->isPositive();
			$category = $tx['categoryId'] !== null ? ($categories[$tx['categoryId']] ?? null) : null;
			$uncategorized = $tx['matchStatus'] !== 'categorized' || $category === null;
			$rows[] = $this->row($tx['bookedOn'], $uncategorized ? 'uncategorized' : 'transaction', $income, $amount->abs(), $category,
				$uncategorized ? null : $category->getTaxTreatment(), transactionId: $tx['transactionId'], counterparty: (string) ($tx['counterparty'] ?? ''),
				description: (string) ($tx['note'] ?? $tx['message'] ?? ''), bankAccountName: $tx['bankAccountName']);
		}

		if ($categoryId !== null) {
			$rows = array_values(array_filter($rows, static fn(JournalRowDto $r) => $r->categoryId === $categoryId
				|| ($r->categoryId !== null && isset($categories[$r->categoryId]) && $categories[$r->categoryId]->getParent()?->getId() === $categoryId)));
		}
		usort($rows, static fn(JournalRowDto $a, JournalRowDto $b) => [$a->date, $a->kind === 'uncategorized' ? 1 : 0] <=> [$b->date, $b->kind === 'uncategorized' ? 1 : 0]);
		return new CashJournalDto($f, $t, $rows, self::totals($rows));
	}


	/**
	 * rozpočítání částky úhrady podle vah (poslední kategorie dostane zbytek po zaokrouhlení)
	 * @param list<array{categoryId: ?int, amount: string}> $weights
	 * @return list<array{?int, BigDecimal}>
	 */
	private function split(BigDecimal $amount, array $weights): array
	{
		$total = BigDecimal::zero();
		foreach ($weights as $w) {
			$total = $total->plus(BigDecimal::of($w['amount'])->abs());
		}
		if ($total->isZero() || count($weights) === 1) {
			return [[$weights[0]['categoryId'] ?? null, $amount]];
		}
		$parts = [];
		$rest = $amount;
		foreach ($weights as $i => $w) {
			if ($i === count($weights) - 1) {
				$parts[] = [$w['categoryId'], $rest];
				break;
			}
			$part = $amount->multipliedBy(BigDecimal::of($w['amount'])->abs())->dividedBy($total, 2, RoundingMode::HalfUp);
			$parts[] = [$w['categoryId'], $part];
			$rest = $rest->minus($part);
		}
		return array_values(array_filter($parts, static fn(array $p) => !$p[1]->isZero()));
	}


	private function row(
		string $date,
		string $kind,
		bool $income,
		BigDecimal $amount,
		?FinanceCategory $category,
		?TaxTreatment $treatment,
		?int $documentId = null,
		?string $documentDirection = null,
		?string $documentNumber = null,
		?string $supplierNumber = null,
		?int $transactionId = null,
		string $counterparty = '',
		string $description = '',
		?string $bankAccountName = null,
	): JournalRowDto {
		$zero = '0.00';
		$value = (string) $amount->toScale(2);
		$column = $kind === 'uncategorized' ? null : match ($treatment) {
			TaxTreatment::Taxable => $income ? 'incomeTaxable' : 'expenseTaxable',
			TaxTreatment::NonTaxable, TaxTreatment::Personal => $income ? 'incomeNonTaxable' : 'expenseNonTaxable',
			TaxTreatment::Transfer => 'transfer',
			null => null,
		};
		return new JournalRowDto(
			date: $date,
			kind: $kind,
			direction: $income ? 'income' : 'expense',
			amount: $value,
			documentId: $documentId,
			documentDirection: $documentDirection,
			documentNumber: $documentNumber,
			supplierNumber: $supplierNumber,
			transactionId: $transactionId,
			counterparty: $counterparty,
			description: $description,
			categoryId: $category?->getId(),
			categoryName: $category?->getPath(),
			groupName: $category?->getParent()?->getName(),
			taxTreatment: $treatment?->value,
			incomeTaxable: $column === 'incomeTaxable' ? $value : $zero,
			incomeNonTaxable: $column === 'incomeNonTaxable' ? $value : $zero,
			expenseTaxable: $column === 'expenseTaxable' ? $value : $zero,
			expenseNonTaxable: $column === 'expenseNonTaxable' ? $value : $zero,
			transfer: $column === 'transfer' ? ($income ? $value : '-' . $value) : $zero,
			bankAccountName: $bankAccountName,
		);
	}


	/** @param list<JournalRowDto> $rows */
	private static function totals(array $rows): JournalTotalsDto
	{
		$sum = ['incomeTaxable' => BigDecimal::zero(), 'incomeNonTaxable' => BigDecimal::zero(), 'expenseTaxable' => BigDecimal::zero(),
			'expenseNonTaxable' => BigDecimal::zero(), 'transfer' => BigDecimal::zero()];
		$uncategorized = 0;
		$uncategorizedAmount = BigDecimal::zero();
		foreach ($rows as $row) {
			if ($row->kind === 'uncategorized') {
				$uncategorized++;
				$uncategorizedAmount = $uncategorizedAmount->plus($row->direction === 'income' ? $row->amount : BigDecimal::of($row->amount)->negated());
				continue;
			}
			foreach (array_keys($sum) as $column) {
				$sum[$column] = $sum[$column]->plus($row->$column);
			}
		}
		$s = static fn(BigDecimal $v): string => (string) $v->toScale(2);
		return new JournalTotalsDto(
			$s($sum['incomeTaxable']), $s($sum['incomeNonTaxable']), $s($sum['expenseTaxable']), $s($sum['expenseNonTaxable']), $s($sum['transfer']),
			$s($sum['incomeTaxable']->minus($sum['expenseTaxable'])), $uncategorized, $s($uncategorizedAmount),
		);
	}
}
