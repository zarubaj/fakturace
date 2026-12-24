<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Finance\FinanceReadModel;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;


final class DbalFinanceReadModel implements FinanceReadModel
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function payments(int $companyId, string $from, string $to, ?int $bankAccountId): array
	{
		$rows = $this->em->getConnection()->fetchAllAssociative(
			'SELECT p.id AS payment_id, p.paid_on, ROUND(p.native_amount_amount * ' . AccountingDocuments::taxBaseRatio('d') . ", 2) AS native_amount_amount, d.id AS document_id, d.direction, d.number, d.supplier_number,
				IF(d.direction = 'received', d.supplier_name, d.customer_name) AS party, d.category_id, d.tax_deductible,
				p.bank_account_id, a.name AS bank_account_name,
				(SELECT i.name FROM document_item i WHERE i.document_id = d.id ORDER BY i.position LIMIT 1) AS first_item
			FROM payment p
			JOIN document d ON d.id = p.document_id
			LEFT JOIN bank_account a ON a.id = p.bank_account_id
			WHERE p.company_id = :company AND d.company_id = :company AND " . AccountingDocuments::condition('d') . "
				AND p.paid_on BETWEEN :from AND :to" . ($bankAccountId !== null ? ' AND p.bank_account_id = :account' : '') . '
			ORDER BY p.paid_on, p.id',
			['company' => $companyId, 'from' => $from, 'to' => $to] + ($bankAccountId !== null ? ['account' => $bankAccountId] : []),
		);
		return array_map(static fn(array $r): array => [
			'paymentId' => (int) $r['payment_id'],
			'paidOn' => (string) $r['paid_on'],
			'nativeAmount' => (string) $r['native_amount_amount'],
			'documentId' => (int) $r['document_id'],
			'direction' => (string) $r['direction'],
			'number' => $r['number'] === null ? null : (string) $r['number'],
			'supplierNumber' => $r['supplier_number'] === null ? null : (string) $r['supplier_number'],
			'party' => (string) $r['party'],
			'categoryId' => $r['category_id'] === null ? null : (int) $r['category_id'],
			'taxDeductible' => $r['tax_deductible'] === null ? null : (bool) $r['tax_deductible'],
			'bankAccountId' => $r['bank_account_id'] === null ? null : (int) $r['bank_account_id'],
			'bankAccountName' => $r['bank_account_name'] === null ? null : (string) $r['bank_account_name'],
			'description' => (string) ($r['first_item'] ?? ''),
		], $rows);
	}


	public function itemWeights(array $documentIds): array
	{
		if ($documentIds === []) {
			return [];
		}
		$rows = $this->em->getConnection()->fetchAllAssociative(
			'SELECT i.document_id, COALESCE(i.category_id, d.category_id) AS category_id, SUM(i.line_total_with_vat_amount) AS amount
			FROM document_item i JOIN document d ON d.id = i.document_id
			WHERE i.document_id IN (?)
			GROUP BY i.document_id, COALESCE(i.category_id, d.category_id)
			ORDER BY i.document_id, MIN(i.position)',
			[array_values(array_unique($documentIds))],
			[ArrayParameterType::INTEGER],
		);
		$weights = [];
		foreach ($rows as $r) {
			$weights[(int) $r['document_id']][] = [
				'categoryId' => $r['category_id'] === null ? null : (int) $r['category_id'],
				'amount' => (string) $r['amount'],
			];
		}
		return $weights;
	}


	public function transactions(int $companyId, string $from, string $to, ?int $bankAccountId): array
	{
		$rows = $this->em->getConnection()->fetchAllAssociative(
			"SELECT t.id, t.booked_on, t.amount_amount, t.amount_currency, t.category_id, t.match_status,
				COALESCE(t.counterparty_name, CONCAT(t.counterparty_account, '/', t.counterparty_bank_code), t.counterparty_account) AS counterparty,
				t.message, t.note, a.id AS bank_account_id, a.name AS bank_account_name
			FROM bank_transaction t JOIN bank_account a ON a.id = t.bank_account_id
			WHERE a.company_id = :company AND t.booked_on BETWEEN :from AND :to AND t.match_status IN ('categorized', 'unmatched')"
				. ($bankAccountId !== null ? ' AND a.id = :account' : '') . '
			ORDER BY t.booked_on, t.id',
			['company' => $companyId, 'from' => $from, 'to' => $to] + ($bankAccountId !== null ? ['account' => $bankAccountId] : []),
		);
		return array_map(static fn(array $r): array => [
			'transactionId' => (int) $r['id'],
			'bookedOn' => (string) $r['booked_on'],
			'amount' => (string) $r['amount_amount'],
			'currency' => (string) $r['amount_currency'],
			'categoryId' => $r['category_id'] === null ? null : (int) $r['category_id'],
			'matchStatus' => (string) $r['match_status'],
			'counterparty' => $r['counterparty'] === null ? null : (string) $r['counterparty'],
			'message' => $r['message'] === null ? null : (string) $r['message'],
			'note' => $r['note'] === null ? null : (string) $r['note'],
			'bankAccountId' => (int) $r['bank_account_id'],
			'bankAccountName' => (string) $r['bank_account_name'],
		], $rows);
	}
}
