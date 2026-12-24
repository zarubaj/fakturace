<?php

declare(strict_types=1);

namespace App\Model\Recurring;

use App\Model\Shared\NotFound;


interface RecurringDocumentRepository
{
	/** @throws NotFound */
	public function get(int $companyId, int $id): RecurringDocument;


	/** @return list<RecurringDocument> šablony firmy podle názvu */
	public function list(int $companyId): array;


	/** @return list<int> id aktivních šablon, které mají k danému dni vystavit doklad (všechny firmy, nebo jedna) */
	public function listDueIds(\DateTimeImmutable $date, ?int $companyId = null): array;


	/** @throws NotFound */
	public function getById(int $id): RecurringDocument;


	/** uloží rozpracované změny a znovu načte šablonu se zámkem řádku (souběžné běhy plánovače) */
	public function lock(RecurringDocument $template): void;


	/** @return array<int, int> počet vystavených dokladů podle šablony (id → počet) */
	public function documentCounts(int $companyId): array;


	public function add(RecurringDocument $template): void;


	/** smaže šablonu hned (uloží rozpracované změny a vyčistí načtené entity – doklady šablony zůstanou bez vazby) */
	public function remove(RecurringDocument $template): void;
}
