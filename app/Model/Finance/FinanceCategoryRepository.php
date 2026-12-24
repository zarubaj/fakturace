<?php

declare(strict_types=1);

namespace App\Model\Finance;

use App\Model\Shared\NotFound;


/** Kategorie příjmů a výdajů firmy; vše filtrované podle company_id. */
interface FinanceCategoryRepository
{
	/** @throws NotFound */
	public function get(int $companyId, int $id): FinanceCategory;


	public function findByCode(int $companyId, string $code): ?FinanceCategory;


	/** @return list<FinanceCategory> seřazené: skupiny a samostatné kategorie podle pořadí, podkategorie pod skupinou */
	public function list(int $companyId, bool $onlyActive = false): array;


	/** @return list<FinanceCategory> */
	public function children(FinanceCategory $group): array;


	/** počet odkazů (podkategorie, doklady, položky, pohyby, pravidla) – smazat jde jen nepoužitou */
	public function countUsages(FinanceCategory $category): int;


	public function add(FinanceCategory $category): void;


	public function remove(FinanceCategory $category): void;
}
