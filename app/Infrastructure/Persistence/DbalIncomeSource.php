<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Tax\IncomeSource;
use Brick\Money\Money;
use Doctrine\ORM\EntityManagerInterface;


/**
 * Příjmy (platby, u plátce jen základ) a výnosy / obrat (faktury podle data plnění bez DPH) přímým SQL – jen vystavené účetní doklady (AccountingDocuments), stornované se
 * nezapočtou, výzvy k úhradě ani jejich platby nikdy (ADR 0008).
 */
final class DbalIncomeSource implements IncomeSource
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function paymentsByMonth(int $companyId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
	{
		$rows = $this->em->getConnection()->fetchAllKeyValue(
			'SELECT MONTH(p.paid_on) AS m, ROUND(SUM(p.native_amount_amount * ' . AccountingDocuments::taxBaseRatio('d') . "), 2) AS total
			FROM payment p
			JOIN document d ON d.id = p.document_id
			WHERE p.company_id = :company AND d.company_id = :company AND d.direction = 'issued' AND d.status = 'issued'
				AND " . AccountingDocuments::condition('d') . '
				AND p.paid_on BETWEEN :from AND :to
			GROUP BY MONTH(p.paid_on)',
			['company' => $companyId, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
		);
		return self::months($rows);
	}


	public function revenueByMonth(int $companyId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
	{
		$rows = $this->em->getConnection()->fetchAllKeyValue(
			// obrat § 4a = úplaty bez daně: základ v Kč kurzem dokladu (u dokladu bez DPH = celková částka)
			"SELECT MONTH(COALESCE(d.taxable_supply_date, d.issue_date)) AS m, SUM(ROUND(d.subtotal_amount * d.exchange_rate, 2)) AS total FROM document d
			WHERE d.company_id = ? AND d.direction = 'issued' AND d.status = 'issued' AND " . AccountingDocuments::condition('d') . '
				AND COALESCE(d.taxable_supply_date, d.issue_date) BETWEEN ? AND ?
			GROUP BY MONTH(COALESCE(d.taxable_supply_date, d.issue_date))',
			[$companyId, $from->format('Y-m-d'), $to->format('Y-m-d')],
		);
		return self::months($rows);
	}


	public function activeYears(int $companyId): array
	{
		$accounting = AccountingDocuments::condition('d');
		return array_map(intval(...), $this->em->getConnection()->fetchFirstColumn(
			"SELECT YEAR(d.issue_date) AS y FROM document d WHERE d.company_id = :company AND d.direction = 'issued' AND $accounting
			UNION SELECT YEAR(p.paid_on) FROM payment p JOIN document d ON d.id = p.document_id
				WHERE p.company_id = :company AND d.direction = 'issued' AND $accounting
			ORDER BY 1 DESC",
			['company' => $companyId],
		));
	}


	/**
	 * @param array<mixed> $rows měsíc → součet
	 * @return array<int, Money>
	 */
	private static function months(array $rows): array
	{
		$months = [];
		for ($m = 1; $m <= 12; $m++) {
			$months[$m] = Money::of((string) ($rows[$m] ?? $rows[(string) $m] ?? '0'), 'CZK');
		}
		return $months;
	}
}
