<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Model\Finance\TaxTreatment;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\MatchStatus;
use App\Model\Payment\PaymentRule;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Použití pravidel plateb na nespárované pohyby bez dokladu (po párování s doklady) a zařazení
 * převodu mezi vlastními účty i s protipohybem.
 */
final class PaymentRuleService
{
	public function __construct(
		private readonly BankTransactionRepository $transactions,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param list<BankTransaction> $transactions
	 * Pohyb, kterému pravidlo vyhoví, ale jeho kategorii přiřadit nejde (směr, neaktivní), a nezařadí ho ani jiné
	 * pravidlo, se vrátí jako přeskočený – jinak by uživatel nevěděl, proč se nezařadil.
	 */
	public function apply(array $transactions): PaymentRuleResultDto
	{
		$rules = [];
		$count = $skipped = 0;
		$skippedRules = [];
		foreach ($transactions as $transaction) {
			if ($transaction->getMatchStatus() !== MatchStatus::Unmatched || $transaction->getPayments() !== []) {
				continue;
			}
			$companyId = $transaction->getBankAccount()->getCompany()->getId();
			$rules[$companyId] ??= $this->transactions->listRules($companyId, onlyActive: true);
			$failed = [];
			foreach ($rules[$companyId] as $rule) {
				if ($rule->matches($transaction)) {
					try {
						$this->categorize($transaction, $rule);
					} catch (DomainError) {
						$failed[$rule->getId()] = $rule->getName(); // kategorii nejde přiřadit – zkusit další pravidlo
						continue;
					}
					$count++;
					continue 2;
				}
			}
			if ($failed !== []) {
				$skipped++;
				$skippedRules += $failed;
			}
		}
		return new PaymentRuleResultDto(count($transactions), $count, $skipped, array_values($skippedRules));
	}


	public function categorize(BankTransaction $transaction, PaymentRule $rule): void
	{
		$transaction->categorize($rule->getCategory(), $rule->getNote() !== '' ? $rule->getNote() : null, $rule);
		$rule->markApplied($this->clock->now());
		$this->linkTransfer($transaction);
	}


	/** převod mezi vlastními účty: dohledá protipohyb (opačný směr, stejná částka, ±2 dny) a zařadí ho stejně */
	public function linkTransfer(BankTransaction $transaction): ?BankTransaction
	{
		$category = $transaction->getCategory();
		if ($category === null || $category->getTaxTreatment() !== TaxTreatment::Transfer) {
			return null;
		}
		$counterpart = $this->transactions->findTransferCounterpart($transaction);
		if ($counterpart === null) {
			return null;
		}
		if ($counterpart->getCategory() === null) {
			$counterpart->categorize($category, $transaction->getNote(), $transaction->getPaymentRule());
		}
		$transaction->linkCounterpart($counterpart);
		$counterpart->linkCounterpart($transaction);
		return $counterpart;
	}
}
