<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Company\PaymentMethod;
use App\Model\Company\Unit;
use App\Model\Finance\FinanceCategory;
use App\Model\Shared\NotFound;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineCompanyRepository implements CompanyRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $accountId, int $companyId): Company
	{
		return $this->em->getRepository(Company::class)->findOneBy(['id' => $companyId, 'account' => $accountId])
			?? throw NotFound::entity('company', $companyId);
	}


	public function lock(Company $company): void
	{
		$this->em->flush();
		$this->em->refresh($company, LockMode::PESSIMISTIC_WRITE);
	}


	public function listByAccount(int $accountId): array
	{
		return $this->em->getRepository(Company::class)->findBy(['account' => $accountId], ['name' => 'ASC', 'id' => 'ASC']);
	}


	public function getBankAccount(int $companyId, int $id): BankAccount
	{
		return $this->em->getRepository(BankAccount::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('bank_account', $id);
	}


	public function listBankAccounts(int $companyId, bool $onlyActive = false): array
	{
		return $this->em->getRepository(BankAccount::class)->findBy(
			['company' => $companyId] + ($onlyActive ? ['active' => true] : []),
			['sortOrder' => 'ASC', 'id' => 'ASC'],
		);
	}


	public function getUnit(int $companyId, int $id): Unit
	{
		return $this->em->getRepository(Unit::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('unit', $id);
	}


	public function listUnits(int $companyId, bool $onlyActive = false): array
	{
		return $this->em->getRepository(Unit::class)->findBy(
			['company' => $companyId] + ($onlyActive ? ['active' => true] : []),
			['sortOrder' => 'ASC', 'id' => 'ASC'],
		);
	}


	public function getPaymentMethod(int $companyId, int $id): PaymentMethod
	{
		return $this->em->getRepository(PaymentMethod::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('payment_method', $id);
	}


	public function listPaymentMethods(int $companyId, bool $onlyActive = false): array
	{
		return $this->em->getRepository(PaymentMethod::class)->findBy(
			['company' => $companyId] + ($onlyActive ? ['active' => true] : []),
			['id' => 'ASC'],
		);
	}


	public function add(Company|BankAccount|Unit|PaymentMethod|FinanceCategory $entity): void
	{
		$this->em->persist($entity);
	}


	public function remove(Unit $entity): void
	{
		$this->em->remove($entity);
	}
}
