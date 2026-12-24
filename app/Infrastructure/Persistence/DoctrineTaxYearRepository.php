<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Tax\TaxYearProfile;
use App\Model\Tax\TaxYearRepository;
use App\Model\Tax\TaxYearSnapshot;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineTaxYearRepository implements TaxYearRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function findProfile(int $companyId, int $year): ?TaxYearProfile
	{
		return $this->em->getRepository(TaxYearProfile::class)->findOneBy(['company' => $companyId, 'year' => $year]);
	}


	public function profileYears(int $companyId): array
	{
		return array_map(intval(...), $this->em->getConnection()->fetchFirstColumn(
			'SELECT year FROM tax_year_profile WHERE company_id = ? ORDER BY year DESC',
			[$companyId],
		));
	}


	public function latestSnapshot(TaxYearProfile $profile): ?TaxYearSnapshot
	{
		return $this->em->getRepository(TaxYearSnapshot::class)->findOneBy(['profile' => $profile], ['id' => 'DESC']);
	}


	public function snapshots(TaxYearProfile $profile): array
	{
		/** @var list<TaxYearSnapshot> */
		return $this->em->getRepository(TaxYearSnapshot::class)->findBy(['profile' => $profile], ['id' => 'DESC']);
	}


	public function add(TaxYearProfile|TaxYearSnapshot $entity): void
	{
		$this->em->persist($entity);
	}
}
