<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Finance\CategoryDirection;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Shared\NotFound;


/** Kategorie příjmů a výdajů firmy (strom: skupina, pod ní podkategorie). */
final class ListCategoriesQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly FinanceCategoryRepository $categories,
	) {
	}


	/**
	 * @param array<mixed> $input filtr (FinanceInputs::categoryFilter)
	 * @return list<CategoryDto>
	 */
	public function handle(TenantContext $ctx, array $input = []): array
	{
		$ctx->requireAnyScope('expenses:read', 'invoices:read', 'settings:read');
		$v = InputValidator::validate(FinanceInputs::categoryFilter(), $input);
		$direction = isset($v['direction']) && is_string($v['direction']) ? CategoryDirection::from($v['direction']) : null;
		$result = [];
		foreach ($this->categories->list($this->companyId($ctx), (bool) ($v['onlyActive'] ?? false)) as $category) {
			if ($direction === null || $category->getDirection()->allows($direction)) {
				$result[] = CategoryDto::from($category);
			}
		}
		return $result;
	}


	/** @throws NotFound */
	public function get(TenantContext $ctx, int $id): CategoryDto
	{
		$ctx->requireAnyScope('expenses:read', 'invoices:read', 'settings:read');
		return CategoryDto::from($this->categories->get($this->companyId($ctx), $id));
	}


	/** firma musí patřit účtu volajícího */
	private function companyId(TenantContext $ctx): int
	{
		return $this->companies->get($ctx->accountId, $ctx->companyId())->getId();
	}
}
