<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Payment\BankStatementImport;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\BankTransactionFilter;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\MatchStatus;
use App\Model\Payment\PaymentRule;
use App\Model\Shared\NotFound;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;


final class DoctrineBankTransactionRepository implements BankTransactionRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $companyId, int $id): BankTransaction
	{
		$transaction = $this->em->createQueryBuilder()
			->select('t')
			->from(BankTransaction::class, 't')
			->join('t.bankAccount', 'a')
			->where('t.id = :id AND a.company = :company')
			->setParameter('id', $id)
			->setParameter('company', $companyId)
			->getQuery()->getOneOrNullResult();
		return $transaction instanceof BankTransaction ? $transaction : throw NotFound::entity('bank_transaction', $id);
	}


	public function list(int $companyId, BankTransactionFilter $filter, int $page, int $limit): array
	{
		$qb = $this->em->createQueryBuilder()
			->select('t')
			->from(BankTransaction::class, 't')
			->join('t.bankAccount', 'a')
			->where('a.company = :company')
			->setParameter('company', $companyId)
			->orderBy('t.bookedOn', 'DESC')
			->addOrderBy('t.id', 'DESC')
			->setFirstResult(($page - 1) * $limit)
			->setMaxResults($limit);
		if ($filter->bankAccountId !== null) {
			$qb->andWhere('a.id = :account')->setParameter('account', $filter->bankAccountId);
		}
		if ($filter->status !== null) {
			$qb->andWhere('t.matchStatus = :status')->setParameter('status', $filter->status->value);
		}
		if ($filter->incoming !== null) {
			$qb->andWhere($filter->incoming ? 't.amount.amount > 0' : 't.amount.amount < 0');
		}
		if ($filter->from !== null) {
			$qb->andWhere('t.bookedOn >= :from')->setParameter('from', $filter->from->format('Y-m-d'));
		}
		if ($filter->to !== null) {
			$qb->andWhere('t.bookedOn <= :to')->setParameter('to', $filter->to->format('Y-m-d'));
		}
		if ($filter->importId !== null) {
			$qb->andWhere('IDENTITY(t.importBatch) = :import')->setParameter('import', $filter->importId);
		}
		if ($filter->query !== null && trim($filter->query) !== '') {
			$qb->andWhere('t.variableSymbol LIKE :q OR t.counterpartyAccount LIKE :q OR t.counterpartyName LIKE :q OR t.message LIKE :q')
				->setParameter('q', '%' . addcslashes(trim($filter->query), '%_') . '%');
		}
		$paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);
		/** @var list<BankTransaction> $items */
		$items = iterator_to_array($paginator, false);
		return ['items' => $items, 'total' => count($paginator)];
	}


	public function existingExternalIds(int $bankAccountId, array $externalIds): array
	{
		if ($externalIds === []) {
			return [];
		}
		return array_map(strval(...), $this->em->getConnection()->fetchFirstColumn(
			'SELECT external_id FROM bank_transaction WHERE bank_account_id = ? AND external_id IN (?)',
			[$bankAccountId, $externalIds],
			[\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::STRING],
		));
	}


	public function hasUnmatchedIncoming(int $companyId, string $variableSymbol): bool
	{
		return (bool) $this->em->getConnection()->fetchOne(
			"SELECT 1 FROM bank_transaction t JOIN bank_account a ON a.id = t.bank_account_id
			WHERE a.company_id = ? AND t.variable_symbol = ? AND t.match_status = 'unmatched' AND t.amount_amount > 0 LIMIT 1",
			[$companyId, $variableSymbol],
		);
	}


	public function listUnmatched(int $companyId, ?int $bankAccountId = null): array
	{
		$qb = $this->em->createQueryBuilder()
			->select('t')
			->from(BankTransaction::class, 't')
			->join('t.bankAccount', 'a')
			->where('a.company = :company AND t.matchStatus = :status')
			->setParameter('company', $companyId)
			->setParameter('status', MatchStatus::Unmatched->value)
			->orderBy('t.bookedOn', 'ASC')
			->addOrderBy('t.id', 'ASC');
		if ($bankAccountId !== null) {
			$qb->andWhere('a.id = :account')->setParameter('account', $bankAccountId);
		}
		/** @var list<BankTransaction> */
		return $qb->getQuery()->getResult();
	}


	public function getImport(int $companyId, int $id): BankStatementImport
	{
		return $this->em->getRepository(BankStatementImport::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('bank_statement_import', $id);
	}


	public function listImports(int $companyId, int $limit): array
	{
		/** @var list<BankStatementImport> */
		return $this->em->getRepository(BankStatementImport::class)->findBy(['company' => $companyId], ['createdAt' => 'DESC', 'id' => 'DESC'], $limit);
	}


	public function add(BankTransaction|BankStatementImport|PaymentRule $entity): void
	{
		$this->em->persist($entity);
	}


	public function remove(PaymentRule $entity): void
	{
		$this->em->remove($entity);
	}


	public function getRule(int $companyId, int $id): PaymentRule
	{
		return $this->em->getRepository(PaymentRule::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('payment_rule', $id);
	}


	public function listRules(int $companyId, bool $onlyActive = false): array
	{
		return $this->em->getRepository(PaymentRule::class)->findBy(
			['company' => $companyId] + ($onlyActive ? ['active' => true] : []),
			['priority' => 'ASC', 'id' => 'ASC'],
		);
	}


	public function findTransferCounterpart(BankTransaction $transaction): ?BankTransaction
	{
		$amount = $transaction->getAmount();
		/** @var list<BankTransaction> $candidates */
		$candidates = $this->em->createQueryBuilder()
			->select('t')
			->from(BankTransaction::class, 't')
			->join('t.bankAccount', 'a')
			->where('a.company = :company AND a.id <> :account AND t.amount.amount = :amount AND t.amount.currency = :currency')
			->andWhere('t.bookedOn BETWEEN :from AND :to AND t.matchStatus IN (:open)')
			->setParameter('company', $transaction->getBankAccount()->getCompany()->getId())
			->setParameter('account', $transaction->getBankAccount()->getId())
			->setParameter('amount', (string) $amount->negated()->getAmount())
			->setParameter('currency', $amount->getCurrency()->getCurrencyCode())
			->setParameter('from', $transaction->getBookedOn()->modify('-2 days')->format('Y-m-d'))
			->setParameter('to', $transaction->getBookedOn()->modify('+2 days')->format('Y-m-d'))
			->setParameter('open', [MatchStatus::Unmatched->value, MatchStatus::Categorized->value], ArrayParameterType::STRING)
			->getQuery()
			->getResult();
		$candidates = array_values(array_filter($candidates, static fn(BankTransaction $t) => $t->getPayments() === []
			&& ($t->getCategory() === null || $t->getCounterpartTransaction() === null)));
		usort($candidates, static fn(BankTransaction $a, BankTransaction $b) => abs($a->getBookedOn()->getTimestamp() - $transaction->getBookedOn()->getTimestamp())
			<=> abs($b->getBookedOn()->getTimestamp() - $transaction->getBookedOn()->getTimestamp()));
		return $candidates[0] ?? null;
	}
}
