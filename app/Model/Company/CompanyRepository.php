<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Finance\FinanceCategory;
use App\Model\Shared\NotFound;


/** Firma a její číselníky; všechny metody filtrují podle tenantu (account_id / company_id). */
interface CompanyRepository
{
	/** @throws NotFound firma neexistuje nebo nepatří účtu */
	public function get(int $accountId, int $companyId): Company;


	/** zámek řádku firmy do konce transakce (souběžné změny registrací k DPH) */
	public function lock(Company $company): void;


	/** @return list<Company> */
	public function listByAccount(int $accountId): array;


	/** @throws NotFound */
	public function getBankAccount(int $companyId, int $id): BankAccount;


	/** @return list<BankAccount> */
	public function listBankAccounts(int $companyId, bool $onlyActive = false): array;


	/** @throws NotFound */
	public function getUnit(int $companyId, int $id): Unit;


	/** @return list<Unit> */
	public function listUnits(int $companyId, bool $onlyActive = false): array;


	/** @throws NotFound */
	public function getPaymentMethod(int $companyId, int $id): PaymentMethod;


	/** @return list<PaymentMethod> */
	public function listPaymentMethods(int $companyId, bool $onlyActive = false): array;


	public function add(Company|BankAccount|Unit|PaymentMethod|FinanceCategory $entity): void;


	public function remove(Unit $entity): void;
}
