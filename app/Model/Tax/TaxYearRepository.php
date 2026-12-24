<?php

declare(strict_types=1);

namespace App\Model\Tax;


interface TaxYearRepository
{
	public function findProfile(int $companyId, int $year): ?TaxYearProfile;


	/** @return list<int> roky s uloženým profilem */
	public function profileYears(int $companyId): array;


	public function latestSnapshot(TaxYearProfile $profile): ?TaxYearSnapshot;


	/** @return list<TaxYearSnapshot> od nejnovějšího */
	public function snapshots(TaxYearProfile $profile): array;


	public function add(TaxYearProfile|TaxYearSnapshot $entity): void;
}
