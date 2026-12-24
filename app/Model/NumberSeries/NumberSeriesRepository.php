<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;

use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\Shared\NotFound;


interface NumberSeriesRepository
{
	/** @throws NotFound řada neexistuje nebo nepatří firmě */
	public function get(int $companyId, int $id): NumberSeries;


	/** @return list<NumberSeries> */
	public function list(int $companyId, ?DocumentType $type = null, bool $onlyActive = false): array;


	public function findDefault(int $companyId, DocumentType $type, DocumentDirection $direction = DocumentDirection::Issued): ?NumberSeries;


	public function add(NumberSeries $series): void;


	public function remove(NumberSeries $series): void;
}
