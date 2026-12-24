<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Company\CompanyDto;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\FieldError;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Shared\NotFound;


/** Výchozí kategorie firmy: pro vydané faktury (příjem) a pro účtenky / přijaté doklady (výdaj). */
final class SaveCategoryDefaultsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly FinanceCategoryRepository $categories,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input FinanceInputs::categoryDefaults() */
	public function handle(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireAnyScope('settings:write', 'expenses:write');
		$v = InputValidator::validate(FinanceInputs::categoryDefaults(), $input);
		return $this->transaction->run(function () use ($ctx, $v): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$errors = [];
			$find = function (string $field) use ($company, $v, &$errors): ?FinanceCategory {
				if (!isset($v[$field]) || !is_scalar($v[$field])) {
					return null;
				}
				try {
					return $this->categories->get($company->getId(), (int) $v[$field]);
				} catch (NotFound) {
					$errors[] = new FieldError($field, 'not_found');
					return null;
				}
			};
			$income = $find('defaultIncomeCategoryId');
			$expense = $find('defaultExpenseCategoryId');
			if ($errors !== []) {
				throw new ValidationFailed($errors);
			}
			$company->setDefaultCategories($income, $expense);
			$this->transaction->flush();
			$this->audit->record($ctx, 'finance_category.defaults_updated', 'company', $company->getId(), [
				'income' => $income?->getPath(), 'expense' => $expense?->getPath(),
			]);
			return CompanyDto::from($company);
		});
	}
}
