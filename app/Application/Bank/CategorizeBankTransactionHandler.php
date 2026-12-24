<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Shared\NotFound;


/** Ruční zařazení pohybu bez dokladu do kategorie (osobní výběr, daň, pojistné, poplatek, převod…), nebo zrušení. */
final class CategorizeBankTransactionHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $transactions,
		private readonly FinanceCategoryRepository $categories,
		private readonly PaymentRuleService $rules,
		private readonly GetBankTransactionQuery $query,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input BankInputs::categorize() */
	public function handle(TenantContext $ctx, int $transactionId, array $input): BankTransactionDetailDto
	{
		$ctx->requireScope('bank:write');
		$v = InputValidator::validate(BankInputs::categorize(), $input);
		return $this->transaction->run(function () use ($ctx, $transactionId, $v): BankTransactionDetailDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$transaction = $this->transactions->get($company->getId(), $transactionId);
			$category = null;
			if (isset($v['categoryId'])) {
				try {
					$category = $this->categories->get($company->getId(), (int) $v['categoryId']);
				} catch (NotFound) {
					throw ValidationFailed::field('categoryId', 'not_found');
				}
			}
			$previous = $transaction->getCounterpartTransaction();
			$transaction->categorize($category, isset($v['note']) ? (string) $v['note'] : null);
			$counterpart = $category !== null ? $this->rules->linkTransfer($transaction) : null;
			if ($category === null && $previous !== null && $previous->getCounterpartTransaction() === $transaction) {
				$previous->categorize(null); // zrušení převodu ruší i zařazení protipohybu
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $category === null ? 'bank_transaction.uncategorized' : 'bank_transaction.categorized', 'bank_transaction', $transactionId, [
				'category' => $category?->getPath(), 'counterpartTransactionId' => $counterpart?->getId(),
			]);
			return $this->query->detail($transaction);
		});
	}
}
