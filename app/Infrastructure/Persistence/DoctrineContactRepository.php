<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Contact\Contact;
use App\Model\Contact\ContactRepository;
use App\Model\Bank\AccountNumber;
use App\Model\Shared\NotFound;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;


final class DoctrineContactRepository implements ContactRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $accountId, int $id): Contact
	{
		return $this->em->getRepository(Contact::class)->findOneBy(['id' => $id, 'account' => $accountId])
			?? throw NotFound::entity('contact', $id);
	}


	public function list(int $accountId, ?string $query, ?bool $active, int $page, int $limit): array
	{
		$qb = $this->em->createQueryBuilder()
			->select('c')
			->from(Contact::class, 'c')
			->where('c.account = :account')
			->setParameter('account', $accountId)
			->orderBy('c.name')
			->addOrderBy('c.id')
			->setFirstResult(($page - 1) * $limit)
			->setMaxResults($limit);
		if ($active !== null) {
			$qb->andWhere('c.active = :active')->setParameter('active', $active);
		}
		if ($query !== null && trim($query) !== '') {
			$qb->andWhere('c.name LIKE :q OR c.ico LIKE :q OR c.email LIKE :q OR c.address.city LIKE :q')
				->setParameter('q', '%' . addcslashes(trim($query), '%_') . '%');
		}
		$paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);
		/** @var list<Contact> $items */
		$items = iterator_to_array($paginator, false);
		return ['items' => $items, 'total' => count($paginator)];
	}


	public function findByIcoOrName(int $accountId, ?string $ico, string $name): ?Contact
	{
		$qb = $this->em->createQueryBuilder()
			->select('c')
			->from(Contact::class, 'c')
			->where('c.account = :account')
			->setParameter('account', $accountId)
			->orderBy('c.active', 'DESC')
			->addOrderBy('c.id')
			->setMaxResults(1);
		$ico !== null && $ico !== ''
			? $qb->andWhere('c.ico = :ico')->setParameter('ico', $ico)
			: $qb->andWhere('c.name = :name')->setParameter('name', trim($name));
		$contact = $qb->getQuery()->getOneOrNullResult();
		return $contact instanceof Contact ? $contact : null;
	}


	public function findByBankAccount(int $accountId, ?string $accountNumber, ?string $bankCode, ?string $iban = null): array
	{
		$number = $accountNumber === null ? null : AccountNumber::parse($accountNumber)?->account();
		if (($number === null || $bankCode === null) && ($iban === null || $iban === '')) {
			return [];
		}
		$qb = $this->em->createQueryBuilder()
			->select('DISTINCT c')
			->from(Contact::class, 'c')
			->join('c.bankAccounts', 'b')
			->where('c.account = :account')
			->setParameter('account', $accountId)
			->orderBy('c.active', 'DESC')
			->addOrderBy('c.id');
		$or = [];
		if ($number !== null && $bankCode !== null) {
			$or[] = '(b.accountNumber = :number AND b.bankCode = :bankCode)';
			$qb->setParameter('number', $number)->setParameter('bankCode', $bankCode);
		}
		if ($iban !== null && $iban !== '') {
			$or[] = 'b.iban = :iban';
			$qb->setParameter('iban', strtoupper(str_replace(' ', '', $iban)));
		}
		$qb->andWhere(implode(' OR ', $or));
		/** @var list<Contact> */
		return $qb->getQuery()->getResult();
	}


	public function add(Contact $contact): void
	{
		$this->em->persist($contact);
	}
}
