<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\NumberSeries\NumberSeries;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\NotFound;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineNumberSeriesRepository implements NumberSeriesRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $companyId, int $id): NumberSeries
	{
		return $this->em->getRepository(NumberSeries::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('number_series', $id);
	}


	public function list(int $companyId, ?DocumentType $type = null, bool $onlyActive = false): array
	{
		$criteria = ['company' => $companyId];
		if ($type !== null) {
			$criteria['documentType'] = $type;
		}
		if ($onlyActive) {
			$criteria['active'] = true;
		}
		return $this->em->getRepository(NumberSeries::class)->findBy($criteria, ['documentType' => 'ASC', 'code' => 'ASC']);
	}


	public function findDefault(int $companyId, DocumentType $type, DocumentDirection $direction = DocumentDirection::Issued): ?NumberSeries
	{
		$repo = $this->em->getRepository(NumberSeries::class);
		// přijaté doklady (faktury i účtenky) sdílí řadu přijatých bez ohledu na typ
		$criteria = ['company' => $companyId, 'direction' => $direction, 'active' => true]
			+ ($direction === DocumentDirection::Issued ? ['documentType' => $type] : []);
		return $repo->findOneBy($criteria + ['isDefault' => true]) ?? $repo->findOneBy($criteria, ['id' => 'ASC']);
	}


	public function add(NumberSeries $series): void
	{
		$this->em->persist($series);
	}


	public function remove(NumberSeries $series): void
	{
		$this->em->remove($series);
	}
}
