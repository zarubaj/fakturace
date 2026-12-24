<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\FieldError;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\PaymentRule;
use App\Model\Payment\PaymentRuleData;
use App\Model\Payment\PaymentRuleDirection;
use App\Model\Shared\NotFound;
use Brick\Math\BigDecimal;


/** Pravidla plateb: seznam, uložení, smazání a použití na nespárované pohyby. */
final class PaymentRulesHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $transactions,
		private readonly FinanceCategoryRepository $categories,
		private readonly PaymentRuleService $service,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @return list<PaymentRuleDto> */
	public function list(TenantContext $ctx): array
	{
		$ctx->requireAnyScope('bank:read', 'expenses:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(PaymentRuleDto::from(...), $this->transactions->listRules($company->getId()));
	}


	public function get(TenantContext $ctx, int $id): PaymentRuleDto
	{
		$ctx->requireAnyScope('bank:read', 'expenses:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return PaymentRuleDto::from($this->transactions->getRule($company->getId(), $id));
	}


	/** @param array<mixed> $input BankInputs::rule() */
	public function save(TenantContext $ctx, ?int $id, array $input): PaymentRuleDto
	{
		$ctx->requireScope('bank:write');
		$v = InputValidator::validate(BankInputs::rule(), $input);
		return $this->transaction->run(function () use ($ctx, $id, $v): PaymentRuleDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$errors = [];
			try {
				$category = $this->categories->get($company->getId(), (int) $v['categoryId']);
			} catch (NotFound) {
				throw ValidationFailed::field('categoryId', 'not_found');
			}
			$bankAccount = null;
			if (isset($v['bankAccountId'])) {
				try {
					$bankAccount = $this->companies->getBankAccount($company->getId(), (int) $v['bankAccountId']);
				} catch (NotFound) {
					$errors[] = new FieldError('bankAccountId', 'not_found');
				}
			}
			if ($errors !== []) {
				throw new ValidationFailed($errors);
			}
			$decimal = static fn(mixed $x): ?BigDecimal => isset($x) && is_scalar($x) ? BigDecimal::of((string) $x) : null;
			$data = new PaymentRuleData(
				name: CompanyMapper::str($v['name']),
				category: $category,
				direction: PaymentRuleDirection::from(CompanyMapper::str($v['direction'] ?? 'any')),
				bankAccount: $bankAccount,
				counterpartyAccount: CompanyMapper::strOrNull($v['counterpartyAccount'] ?? null),
				counterpartyBankCode: CompanyMapper::strOrNull($v['counterpartyBankCode'] ?? null),
				variableSymbol: CompanyMapper::strOrNull($v['variableSymbol'] ?? null),
				specificSymbol: CompanyMapper::strOrNull($v['specificSymbol'] ?? null),
				constantSymbol: CompanyMapper::strOrNull($v['constantSymbol'] ?? null),
				messageContains: CompanyMapper::strOrNull($v['messageContains'] ?? null),
				amountFrom: $decimal($v['amountFrom'] ?? null),
				amountTo: $decimal($v['amountTo'] ?? null),
				note: CompanyMapper::strOrNull($v['note'] ?? null) ?? '',
				priority: (int) ($v['priority'] ?? 0),
				active: (bool) ($v['active'] ?? true),
			);
			if ($id === null) {
				$rule = new PaymentRule($company, $data);
				$this->transactions->add($rule);
			} else {
				$rule = $this->transactions->getRule($company->getId(), $id);
				$rule->update($data);
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'payment_rule.created' : 'payment_rule.updated', 'payment_rule', $rule->getId(), ['name' => $rule->getName()]);
			return PaymentRuleDto::from($rule);
		});
	}


	public function delete(TenantContext $ctx, int $id): void
	{
		$ctx->requireScope('bank:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$rule = $this->transactions->getRule($company->getId(), $id);
			$this->audit->record($ctx, 'payment_rule.deleted', 'payment_rule', $id, ['name' => $rule->getName()]);
			$this->transactions->remove($rule);
		});
	}


	/** použít pravidla na všechny nespárované pohyby bez dokladu */
	public function apply(TenantContext $ctx): PaymentRuleResultDto
	{
		$ctx->requireScope('bank:write');
		return $this->transaction->run(function () use ($ctx): PaymentRuleResultDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$unmatched = $this->transactions->listUnmatched($company->getId());
			$result = $this->service->apply($unmatched);
			$this->transaction->flush();
			$this->audit->record($ctx, 'payment_rule.applied', 'company', $company->getId(), [
				'checked' => $result->checkedCount, 'categorized' => $result->matchedCount, 'skipped' => $result->skippedCount,
			]);
			return $result;
		});
	}
}
