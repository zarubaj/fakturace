<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Document\Document;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentItem;
use App\Model\Document\DocumentFilter;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;
use App\Model\Document\PaymentStatus;
use App\Model\Payment\Payment;
use App\Model\Shared\NotFound;
use Brick\Money\Money;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;


final class DoctrineDocumentRepository implements DocumentRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $companyId, int $id, DocumentDirection $direction = DocumentDirection::Issued, ?DocumentType $type = null): Document
	{
		$type ??= $direction === DocumentDirection::Issued ? DocumentType::Invoice : null;
		$criteria = ['id' => $id, 'company' => $companyId, 'direction' => $direction, 'deletedAt' => null] + ($type !== null ? ['type' => $type] : []);
		return $this->em->getRepository(Document::class)->findOneBy($criteria)
			?? throw NotFound::entity('document', $id);
	}


	public function getById(int $id): Document
	{
		$document = $this->em->find(Document::class, $id);
		return $document === null || $document->isDeleted() ? throw NotFound::entity('document', $id) : $document;
	}


	public function list(int $companyId, DocumentFilter $filter, int $page, int $limit): array
	{
		$qb = $this->em->createQueryBuilder()
			->select('d')
			->from(Document::class, 'd')
			->where('d.company = :company AND d.direction = :direction AND d.deletedAt IS NULL')
			->setParameter('company', $companyId)
			->setParameter('direction', $filter->direction->value)
			// koncepty nahoře, pak podle data vystavení a čísla od nejnovějších
			->addSelect("CASE WHEN d.status = 'draft' THEN 0 ELSE 1 END AS HIDDEN draftFirst")
			->orderBy('draftFirst', 'ASC')
			->addOrderBy('d.issueDate', 'DESC')
			->addOrderBy('d.number', 'DESC')
			->addOrderBy('d.id', 'DESC')
			->setFirstResult(($page - 1) * $limit)
			->setMaxResults($limit);
		if ($filter->types !== []) {
			$qb->andWhere('d.type IN (:types)')->setParameter('types', array_map(static fn($t) => $t->value, $filter->types), ArrayParameterType::STRING);
		}
		if ($filter->categoryId !== null) {
			$qb->andWhere('d.category = :category OR EXISTS (SELECT 1 FROM ' . DocumentItem::class . ' i WHERE i.document = d AND i.category = :category)')
				->setParameter('category', $filter->categoryId);
		}
		if ($filter->contactId !== null) {
			$qb->andWhere('d.contact = :contact')->setParameter('contact', $filter->contactId);
		}
		if ($filter->status !== null) {
			$qb->andWhere('d.status = :status')->setParameter('status', $filter->status->value);
		}
		if ($filter->recurringDocumentId !== null) {
			$qb->andWhere('IDENTITY(d.recurringDocument) = :recurring')->setParameter('recurring', $filter->recurringDocumentId);
		}
		if ($filter->vatMode !== null) {
			$qb->andWhere('d.vatMode = :vatMode')->setParameter('vatMode', $filter->vatMode->value);
		}
		if ($filter->settled !== null) {
			$qb->andWhere($filter->settled ? 'd.settledAt IS NOT NULL' : 'd.settledAt IS NULL');
		}
		if ($filter->paymentStatus !== null) {
			$qb->andWhere('d.paymentStatus = :paymentStatus AND d.status = :issued AND d.settledAt IS NULL')
				->setParameter('paymentStatus', $filter->paymentStatus->value)
				->setParameter('issued', DocumentStatus::Issued->value);
		}
		if ($filter->year !== null) {
			$qb->andWhere('d.issueDate >= :from AND d.issueDate < :to')
				->setParameter('from', sprintf('%04d-01-01', $filter->year))
				->setParameter('to', sprintf('%04d-01-01', $filter->year + 1));
		}
		if ($filter->overdueAt !== null) {
			$qb->andWhere('d.status = :issuedOverdue AND d.paymentStatus IN (:unsettled) AND d.dueDate < :today AND d.settledAt IS NULL')
				->setParameter('issuedOverdue', DocumentStatus::Issued->value)
				->setParameter('unsettled', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value], ArrayParameterType::STRING)
				->setParameter('today', $filter->overdueAt->format('Y-m-d'));
		}
		if ($filter->sent === true) {
			$qb->andWhere('d.sentAt IS NOT NULL');
		} elseif ($filter->sent === false) {
			$qb->andWhere('d.sentAt IS NULL AND d.status = :issuedUnsent')->setParameter('issuedUnsent', DocumentStatus::Issued->value);
		}
		if ($filter->query !== null && trim($filter->query) !== '') {
			$qb->andWhere($filter->direction === DocumentDirection::Received
				? 'd.number LIKE :q OR d.variableSymbol LIKE :q OR d.supplierNumber LIKE :q OR d.supplier.name LIKE :q OR d.supplier.ico LIKE :q'
				: 'd.number LIKE :q OR d.variableSymbol LIKE :q OR d.customer.name LIKE :q OR d.customer.ico LIKE :q')
				->setParameter('q', '%' . addcslashes(trim($filter->query), '%_') . '%');
		}
		$paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);
		/** @var list<Document> $items */
		$items = iterator_to_array($paginator, false);
		return ['items' => $items, 'total' => count($paginator)];
	}


	public function getPayment(int $companyId, int $paymentId): Payment
	{
		return $this->em->getRepository(Payment::class)->findOneBy(['id' => $paymentId, 'company' => $companyId])
			?? throw NotFound::entity('payment', $paymentId);
	}


	public function stats(int $companyId, string $currency, int $year, \DateTimeImmutable $today): array
	{
		$conn = $this->em->getConnection();
		$row = $conn->fetchAssociative(
			"SELECT
				COALESCE(SUM(CASE WHEN issue_date >= :from AND issue_date < :to THEN total_amount END), 0) AS issued,
				COALESCE(SUM(CASE WHEN payment_status IN ('unpaid', 'partially_paid') THEN total_amount - paid_amount_amount END), 0) AS unpaid,
				COALESCE(SUM(CASE WHEN payment_status IN ('unpaid', 'partially_paid') AND due_date < :today THEN total_amount - paid_amount_amount END), 0) AS overdue,
				SUM(CASE WHEN sent_at IS NULL THEN 1 ELSE 0 END) AS unsent
			FROM document d
			WHERE d.company_id = :company AND d.direction = 'issued' AND d.status = 'issued' AND " . AccountingDocuments::condition('d') . ' AND d.total_currency = :currency',
			[
				'from' => sprintf('%04d-01-01', $year),
				'to' => sprintf('%04d-01-01', $year + 1),
				'today' => $today->format('Y-m-d'),
				'company' => $companyId,
				'currency' => $currency,
			],
		) ?: [];
		return [
			'issued' => Money::of((string) ($row['issued'] ?? '0'), $currency),
			'unpaid' => Money::of((string) ($row['unpaid'] ?? '0'), $currency),
			'overdue' => Money::of((string) ($row['overdue'] ?? '0'), $currency),
			'unsent' => (int) ($row['unsent'] ?? 0),
		];
	}


	public function lock(Document $document): void
	{
		// znovu načíst se zámkem: souběžná transakce mohla výzvu mezitím vyřídit (hodnoty v paměti by byly staré)
		$this->em->flush();
		$this->em->refresh($document, LockMode::PESSIMISTIC_WRITE);
	}


	public function listUnsentFromProforma(int $companyId, int $limit): array
	{
		return array_map(intval(...), $this->em->getConnection()->fetchFirstColumn(
			"SELECT d.id FROM document d JOIN document p ON p.id = d.related_document_id AND p.type = 'proforma'
			WHERE d.company_id = ? AND d.type = 'invoice' AND d.status = 'issued' AND d.sent_at IS NULL AND d.deleted_at IS NULL
			ORDER BY d.id LIMIT " . max(1, $limit),
			[$companyId],
		));
	}


	public function listAwaitingInvoice(int $companyId): array
	{
		/** @var list<Document> */
		return $this->em->createQueryBuilder()
			->select('d')
			->from(Document::class, 'd')
			->where('d.company = :company AND d.type = :proforma AND d.status = :issued AND d.paymentStatus IN (:settled) AND d.settledAt IS NULL AND d.deletedAt IS NULL')
			->setParameter('company', $companyId)
			->setParameter('proforma', DocumentType::Proforma->value)
			->setParameter('issued', DocumentStatus::Issued->value)
			->setParameter('settled', [PaymentStatus::Paid->value, PaymentStatus::Overpaid->value], ArrayParameterType::STRING)
			->orderBy('d.issueDate', 'ASC')
			->getQuery()
			->getResult();
	}


	public function listOpen(int $companyId, string $currency, ?string $variableSymbol = null, int $limit = 200, DocumentDirection $direction = DocumentDirection::Issued, ?DocumentType $type = null): array
	{
		$qb = $this->em->createQueryBuilder()
			->select('d')
			->from(Document::class, 'd')
			->where('d.company = :company AND d.direction = :direction AND d.status = :issued AND d.paymentStatus IN (:open) AND d.currency = :currency AND d.deletedAt IS NULL AND d.settledAt IS NULL')
			->setParameter('company', $companyId)
			->setParameter('direction', $direction->value)
			->setParameter('issued', DocumentStatus::Issued->value)
			->setParameter('open', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value], ArrayParameterType::STRING)
			->setParameter('currency', $currency)
			->orderBy('d.dueDate', 'ASC')
			->addOrderBy('d.id', 'ASC')
			->setMaxResults($limit);
		if ($variableSymbol !== null) {
			$qb->andWhere("TRIM(LEADING '0' FROM d.variableSymbol) = :vs")->setParameter('vs', ltrim($variableSymbol, '0'));
		}
		if ($type === null) {
			$qb->andWhere('d.type <> :correction')->setParameter('correction', DocumentType::Correction->value);
		} else {
			$qb->andWhere('d.type = :type')->setParameter('type', $type->value);
		}
		/** @var list<Document> */
		return $qb->getQuery()->getResult();
	}


	public function listOpenByVariableSymbol(int $companyId, string $variableSymbol, DocumentDirection $direction): array
	{
		/** @var list<Document> */
		return $this->em->createQueryBuilder()
			->select('d')
			->from(Document::class, 'd')
			->where('d.company = :company AND d.direction = :direction AND d.status = :issued AND d.paymentStatus IN (:open) AND d.deletedAt IS NULL AND d.settledAt IS NULL')
			->andWhere("TRIM(LEADING '0' FROM d.variableSymbol) = :vs")
			->andWhere('d.type <> :correction')
			->setParameter('correction', DocumentType::Correction->value)
			->setParameter('company', $companyId)
			->setParameter('direction', $direction->value)
			->setParameter('issued', DocumentStatus::Issued->value)
			->setParameter('open', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value], ArrayParameterType::STRING)
			->setParameter('vs', ltrim($variableSymbol, '0'))
			->orderBy('d.dueDate', 'ASC')
			->setMaxResults(50)
			->getQuery()
			->getResult();
	}


	public function issuedIds(?int $companyId = null): array
	{
		$sql = "SELECT id FROM document WHERE direction = 'issued' AND status <> 'draft' AND deleted_at IS NULL" . ($companyId !== null ? ' AND company_id = ?' : '') . ' ORDER BY id';
		return array_map(intval(...), $this->em->getConnection()->fetchFirstColumn($sql, $companyId !== null ? [$companyId] : []));
	}


	public function issuedVatSnapshots(int $companyId, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
	{
		$sql = "SELECT id, number, COALESCE(taxable_supply_date, issue_date) AS day, supplier_vat_payer FROM document
			WHERE company_id = ? AND direction = 'issued' AND type IN ('invoice', 'correction') AND status <> 'draft' AND deleted_at IS NULL";
		$params = [$companyId];
		if ($from !== null) {
			$sql .= ' AND COALESCE(taxable_supply_date, issue_date) >= ?';
			$params[] = $from->format('Y-m-d');
		}
		if ($to !== null) {
			$sql .= ' AND COALESCE(taxable_supply_date, issue_date) <= ?';
			$params[] = $to->format('Y-m-d');
		}
		$rows = $this->em->getConnection()->fetchAllAssociative($sql . ' ORDER BY day, id', $params);
		return array_map(static fn(array $r): array => [
			'id' => (int) $r['id'],
			'number' => (string) $r['number'],
			'date' => new \DateTimeImmutable((string) $r['day']),
			'vatPayer' => (bool) $r['supplier_vat_payer'],
		], $rows);
	}


	public function listCorrections(int $companyId, int $originalId): array
	{
		return $this->em->getRepository(Document::class)->findBy(
			['company' => $companyId, 'relatedDocument' => $originalId, 'type' => DocumentType::Correction, 'deletedAt' => null],
			['id' => 'ASC'],
		);
	}


	public function attachmentCounts(array $documentIds): array
	{
		if ($documentIds === []) {
			return [];
		}
		/** @var array<int|string, int|string> $rows */
		$rows = $this->em->getConnection()->fetchAllKeyValue(
			'SELECT document_id, COUNT(*) FROM document_attachment WHERE document_id IN (?) GROUP BY document_id',
			[$documentIds],
			[ArrayParameterType::INTEGER],
		);
		$counts = [];
		foreach ($rows as $id => $count) {
			$counts[(int) $id] = (int) $count;
		}
		return $counts;
	}


	public function add(Document|Payment $entity): void
	{
		$this->em->persist($entity);
	}


	public function remove(Document|Payment $entity): void
	{
		$this->em->remove($entity);
	}
}
