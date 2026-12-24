<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Shared\NotFound;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineFinanceCategoryRepository implements FinanceCategoryRepository
{
	/** tabulka => sloupec s odkazem na kategorii */
	private const array UsageColumns = [
		'finance_category' => 'parent_id',
		'document' => 'category_id',
		'document_item' => 'category_id',
		'company' => ['default_income_category_id', 'default_expense_category_id'],
		'bank_transaction' => 'category_id',
		'payment_rule' => 'category_id',
	];


	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $companyId, int $id): FinanceCategory
	{
		return $this->em->getRepository(FinanceCategory::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('finance_category', $id);
	}


	public function findByCode(int $companyId, string $code): ?FinanceCategory
	{
		return $this->em->getRepository(FinanceCategory::class)->findOneBy(['company' => $companyId, 'code' => $code]);
	}


	public function list(int $companyId, bool $onlyActive = false): array
	{
		/** @var list<FinanceCategory> $all */
		$all = $this->em->getRepository(FinanceCategory::class)->findBy(
			['company' => $companyId] + ($onlyActive ? ['active' => true] : []),
			['sortOrder' => 'ASC', 'name' => 'ASC', 'id' => 'ASC'],
		);
		// strom: kořeny podle pořadí, pod skupinou její podkategorie
		$children = [];
		foreach ($all as $category) {
			$parent = $category->getParent();
			if ($parent !== null) {
				$children[$parent->getId()][] = $category;
			}
		}
		$result = [];
		foreach ($all as $category) {
			if ($category->getParent() === null) {
				$result[] = $category;
				foreach ($children[$category->getId()] ?? [] as $child) {
					$result[] = $child;
				}
			}
		}
		return $result;
	}


	public function children(FinanceCategory $group): array
	{
		return $this->em->getRepository(FinanceCategory::class)->findBy(['parent' => $group], ['sortOrder' => 'ASC', 'id' => 'ASC']);
	}


	public function countUsages(FinanceCategory $category): int
	{
		$connection = $this->em->getConnection();
		$count = 0;
		foreach (self::UsageColumns as $table => $columns) {
			foreach ((array) $columns as $column) {
				$count += (int) $connection->fetchOne("SELECT COUNT(*) FROM `$table` WHERE `$column` = ?", [$category->getId()]);
			}
		}
		return $count;
	}


	public function add(FinanceCategory $category): void
	{
		$this->em->persist($category);
	}


	public function remove(FinanceCategory $category): void
	{
		$this->em->remove($category);
	}
}
