<?php

declare(strict_types=1);

namespace App\Model\Payment;

use App\Model\Shared\NotFound;


/** Bankovní transakce a importy výpisů; filtruje podle firmy (přes bankovní účet). */
interface BankTransactionRepository
{
	/** @throws NotFound */
	public function get(int $companyId, int $id): BankTransaction;


	/** @return array{items: list<BankTransaction>, total: int} od nejnovějších */
	public function list(int $companyId, BankTransactionFilter $filter, int $page, int $limit): array;


	/**
	 * @param list<string> $externalIds
	 * @return list<string> ty, které už u účtu existují (deduplikace opakovaného importu)
	 */
	public function existingExternalIds(int $bankAccountId, array $externalIds): array;


	/** čeká na VS nespárovaný příchozí pohyb? (smazání výzvy by VS uvolnilo pro jiný doklad) */
	public function hasUnmatchedIncoming(int $companyId, string $variableSymbol): bool;


	/** @return list<BankTransaction> příchozí nespárované transakce firmy (případně jednoho účtu) */
	public function listUnmatched(int $companyId, ?int $bankAccountId = null): array;


	/** @throws NotFound */
	public function getImport(int $companyId, int $id): BankStatementImport;


	/** @return list<BankStatementImport> od nejnovějších */
	public function listImports(int $companyId, int $limit): array;


	/**
	 * protipohyb převodu mezi vlastními účty: stejná absolutní částka, opačný směr, jiný účet firmy, zaúčtování ±2 dny,
	 * bez dokladů; nejbližší datem
	 */
	public function findTransferCounterpart(BankTransaction $transaction): ?BankTransaction;


	public function add(BankTransaction|BankStatementImport|PaymentRule $entity): void;


	public function remove(PaymentRule $entity): void;


	/** @throws \App\Model\Shared\NotFound */
	public function getRule(int $companyId, int $id): PaymentRule;


	/** @return list<PaymentRule> podle priority */
	public function listRules(int $companyId, bool $onlyActive = false): array;
}
