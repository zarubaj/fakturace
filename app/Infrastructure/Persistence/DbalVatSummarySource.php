<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Vat\VatSummarySource;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;


/** Přehled DPH přímým SQL (částky v Kč: u cizí měny *_native, jinak částka dokladu – kurz 1). */
final class DbalVatSummarySource implements VatSummarySource
{
	private const string Issued = "d.company_id = :company AND d.direction = 'issued' AND d.status = 'issued'
		AND COALESCE(d.taxable_supply_date, d.issue_date) BETWEEN :from AND :to";


	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function outputsByRate(int $companyId, string $from, string $to): array
	{
		return $this->rows(
			'SELECT s.vat_rate AS rate, SUM(COALESCE(s.base_native, s.base_amount)) AS base, SUM(COALESCE(s.vat_native, s.vat_amount)) AS vat
			FROM document_vat_summary s JOIN document d ON d.id = s.document_id
			WHERE ' . self::Issued . " AND d.vat_mode = 'with_vat' AND " . AccountingDocuments::condition('d') . '
			GROUP BY s.vat_rate ORDER BY s.vat_rate DESC',
			$companyId, $from, $to,
		);
	}


	public function outputsByMode(int $companyId, string $from, string $to): array
	{
		/** @var array<string, string> $rows */
		$rows = $this->em->getConnection()->fetchAllKeyValue(
			'SELECT d.vat_mode, SUM(ROUND(d.subtotal_amount * d.exchange_rate, 2)) FROM document d
			WHERE ' . self::Issued . " AND d.vat_mode NOT IN ('none', 'with_vat') AND " . AccountingDocuments::condition('d') . '
			GROUP BY d.vat_mode',
			['company' => $companyId, 'from' => $from, 'to' => $to],
		);
		return array_map(strval(...), $rows);
	}


	public function euServices(int $companyId, string $from, string $to): array
	{
		return array_map(static fn(array $r): array => ['dic' => (string) $r['dic'], 'name' => (string) $r['name'], 'value' => (string) $r['value']], $this->em->getConnection()->fetchAllAssociative(
			'SELECT UPPER(REPLACE(d.customer_dic, \' \', \'\')) AS dic, MAX(d.customer_name) AS name, SUM(ROUND(d.subtotal_amount * d.exchange_rate, 2)) AS value
			FROM document d WHERE ' . self::Issued . " AND d.vat_mode = 'eu_reverse_charge' AND " . AccountingDocuments::condition('d') . '
			GROUP BY UPPER(REPLACE(d.customer_dic, \' \', \'\')) ORDER BY dic',
			['company' => $companyId, 'from' => $from, 'to' => $to],
		));
	}


	public function issuedVatDocuments(int $companyId, string $from, string $to): array
	{
		return array_map(static fn(array $r): array => [
			'id' => (int) $r['id'], 'number' => (string) $r['number'], 'dic' => $r['dic'] === null ? null : (string) $r['dic'],
			'date' => (string) $r['date'], 'rate' => (string) $r['rate'], 'base' => (string) $r['base'], 'vat' => (string) $r['vat'], 'total' => (string) $r['total'],
		], $this->em->getConnection()->fetchAllAssociative(
			'SELECT d.id, d.number, d.customer_dic AS dic, COALESCE(d.taxable_supply_date, d.issue_date) AS date, s.vat_rate AS rate,
				COALESCE(s.base_native, s.base_amount) AS base, COALESCE(s.vat_native, s.vat_amount) AS vat, d.native_total_amount AS total
			FROM document_vat_summary s JOIN document d ON d.id = s.document_id
			WHERE ' . self::Issued . " AND d.vat_mode = 'with_vat' AND " . AccountingDocuments::condition('d') . '
			ORDER BY date, d.id, s.vat_rate DESC',
			['company' => $companyId, 'from' => $from, 'to' => $to],
		));
	}


	public function receivedVatLines(int $companyId, array $months): array
	{
		if ($months === []) {
			return [];
		}
		return array_map(static fn(array $r): array => [
			'id' => (int) $r['id'], 'number' => (string) $r['number'], 'supplierNumber' => $r['supplier_number'] === null ? null : (string) $r['supplier_number'],
			'dic' => $r['dic'] === null ? null : (string) $r['dic'], 'date' => (string) $r['date'], 'rate' => (string) $r['rate'],
			'base' => (string) $r['base'], 'vat' => (string) $r['vat'], 'deductible' => (string) $r['deductible'],
			'reverseCharge' => (bool) $r['reverse_charge'], 'total' => (string) $r['total'],
		], $this->em->getConnection()->fetchAllAssociative(
			"SELECT d.id, d.number, d.supplier_number, d.supplier_dic AS dic, COALESCE(d.taxable_supply_date, d.issue_date) AS date, s.vat_rate AS rate,
				ROUND(s.base_amount * d.exchange_rate, 2) AS base, ROUND(s.vat_amount * d.exchange_rate, 2) AS vat,
				IF(d.vat_deductible = 1, ROUND(s.vat_amount * d.exchange_rate * d.vat_deduction_ratio / 100, 2), 0) AS deductible,
				d.reverse_charge, d.native_total_amount AS total
			FROM document_vat_summary s JOIN document d ON d.id = s.document_id
			WHERE d.company_id = ? AND d.direction = 'received' AND d.status = 'issued' AND d.deleted_at IS NULL AND d.vat_deduction_period IN (?)
			ORDER BY date, d.id, s.vat_rate DESC",
			[$companyId, $months],
			[\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::STRING],
		));
	}


	/** @return list<array{rate: string, base: string, vat: string}> */
	private function rows(string $sql, int $companyId, string $from, string $to): array
	{
		return array_map(static fn(array $r): array => ['rate' => (string) $r['rate'], 'base' => (string) $r['base'], 'vat' => (string) $r['vat']],
			$this->em->getConnection()->fetchAllAssociative($sql, ['company' => $companyId, 'from' => $from, 'to' => $to]));
	}
}
