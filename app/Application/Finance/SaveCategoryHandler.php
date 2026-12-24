<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Finance\CategoryDirection;
use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryData;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Finance\TaxTreatment;
use App\Model\Shared\DomainError;


/** Založení / úprava kategorie nebo skupiny; změna směru a režimu skupiny se propíše do podkategorií. */
final class SaveCategoryHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly FinanceCategoryRepository $categories,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, ?int $id, array $input): CategoryDto
	{
		$ctx->requireAnyScope('settings:write', 'expenses:write');
		$v = InputValidator::validate(FinanceInputs::category(), $input);
		return $this->transaction->run(function () use ($ctx, $id, $v): CategoryDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$parentId = isset($v['parentId']) ? (int) $v['parentId'] : null;
			$parent = $parentId !== null ? $this->categories->get($company->getId(), $parentId) : null;
			$existing = $id !== null ? $this->categories->get($company->getId(), $id) : null;
			$isGroup = $existing?->isGroup() ?? (bool) ($v['isGroup'] ?? false);
			$color = isset($v['color']) && is_string($v['color']) ? strtolower($v['color']) : null;
			$data = new FinanceCategoryData(
				name: trim((string) $v['name']),
				direction: CategoryDirection::from((string) ($v['direction'] ?? 'expense')),
				taxTreatment: TaxTreatment::from((string) ($v['taxTreatment'] ?? 'taxable')),
				isGroup: $isGroup,
				parent: $parent,
				color: $color,
				sortOrder: (int) ($v['sortOrder'] ?? 0),
				active: (bool) ($v['active'] ?? true),
			);
			if ($existing === null) {
				$category = new FinanceCategory($company, $data);
				$this->categories->add($category);
			} else {
				if ($parent === $existing) {
					throw new DomainError('finance_category.parent_not_group');
				}
				$category = $existing;
				$category->update($data);
				if ($category->isGroup()) {
					foreach ($this->categories->children($category) as $child) {
						$child->inheritFromParent();
					}
				}
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $existing === null ? 'finance_category.created' : 'finance_category.updated', 'finance_category', $category->getId(), ['name' => $category->getPath()]);
			return CategoryDto::from($category);
		});
	}
}
