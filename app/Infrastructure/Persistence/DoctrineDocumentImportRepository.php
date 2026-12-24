<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Document\Document;
use App\Model\DocumentImport\DocumentImport;
use App\Model\DocumentImport\DocumentImportRepository;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineDocumentImportRepository implements DocumentImportRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function add(DocumentImport $import): void
	{
		$this->em->persist($import);
	}


	public function list(int $companyId, int $limit): array
	{
		/** @var list<DocumentImport> */
		return $this->em->createQueryBuilder()
			->select('i')
			->from(DocumentImport::class, 'i')
			->where('i.company = :company')
			->setParameter('company', $companyId)
			->orderBy('i.createdAt', 'DESC')
			->addOrderBy('i.id', 'DESC')
			->setMaxResults($limit)
			->getQuery()
			->getResult();
	}


	public function existingNumbers(int $companyId, array $numbers): array
	{
		if ($numbers === []) {
			return [];
		}
		$found = [];
		foreach (array_chunk($numbers, 500) as $chunk) {
			$rows = $this->em->createQueryBuilder()
				->select('d.number')
				->from(Document::class, 'd')
				->where('d.company = :company')
				->andWhere('d.number IN (:numbers)')
				->setParameter('company', $companyId)
				->setParameter('numbers', $chunk)
				->getQuery()
				->getSingleColumnResult();
			array_push($found, ...array_map('strval', $rows));
		}
		return $found;
	}


	public function existingSupplierNumbers(int $companyId, array $supplierNumbers): array
	{
		if ($supplierNumbers === []) {
			return [];
		}
		return array_map('strval', $this->em->getConnection()->fetchFirstColumn(
			"SELECT CONCAT(COALESCE(supplier_ico, ''), '|', supplier_number) FROM document
			WHERE company_id = ? AND direction = 'received' AND deleted_at IS NULL AND supplier_number IN (?)",
			[$companyId, $supplierNumbers],
			[\Doctrine\DBAL\ParameterType::INTEGER, \Doctrine\DBAL\ArrayParameterType::STRING],
		));
	}
}
