<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Application\Shared\Transaction;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Shared\DomainError;


/** Smazání vlastní nepoužité kategorie; systémovou nebo použitou jde jen deaktivovat. */
final class DeleteCategoryHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly FinanceCategoryRepository $categories,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @throws DomainError systémová nebo použitá kategorie */
	public function handle(TenantContext $ctx, int $id): void
	{
		$ctx->requireAnyScope('settings:write', 'expenses:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$category = $this->categories->get($this->companies->get($ctx->accountId, $ctx->companyId())->getId(), $id);
			if ($category->isSystem()) {
				throw new DomainError('finance_category.system');
			}
			if ($this->categories->countUsages($category) > 0) {
				throw new DomainError('finance_category.in_use');
			}
			$name = $category->getPath();
			$this->categories->remove($category);
			$this->transaction->flush();
			$this->audit->record($ctx, 'finance_category.deleted', 'finance_category', $id, ['name' => $name]);
		});
	}
}
