<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Recurring\RecurringDocument;
use App\Model\Recurring\RecurringDocumentRepository;
use App\Model\Shared\NotFound;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineRecurringDocumentRepository implements RecurringDocumentRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $companyId, int $id): RecurringDocument
	{
		return $this->em->getRepository(RecurringDocument::class)->findOneBy(['id' => $id, 'company' => $companyId])
			?? throw NotFound::entity('recurring_document', $id);
	}


	public function getById(int $id): RecurringDocument
	{
		return $this->em->find(RecurringDocument::class, $id) ?? throw NotFound::entity('recurring_document', $id);
	}


	public function list(int $companyId): array
	{
		/** @var list<RecurringDocument> */
		return $this->em->getRepository(RecurringDocument::class)->findBy(['company' => $companyId], ['name' => 'ASC', 'id' => 'ASC']);
	}


	public function listDueIds(\DateTimeImmutable $date, ?int $companyId = null): array
	{
		return array_map(intval(...), $this->em->getConnection()->fetchFirstColumn(
			'SELECT id FROM recurring_document WHERE active = 1 AND next_issue_on IS NOT NULL AND next_issue_on <= ?'
				. ($companyId !== null ? ' AND company_id = ?' : '') . ' ORDER BY next_issue_on, id',
			$companyId !== null ? [$date->format('Y-m-d'), $companyId] : [$date->format('Y-m-d')],
		));
	}


	public function lock(RecurringDocument $template): void
	{
		$this->em->flush();
		$this->em->refresh($template, LockMode::PESSIMISTIC_WRITE);
	}


	public function documentCounts(int $companyId): array
	{
		/** @var array<int|string, int|string> $rows */
		$rows = $this->em->getConnection()->fetchAllKeyValue(
			'SELECT recurring_document_id, COUNT(*) FROM document WHERE company_id = ? AND recurring_document_id IS NOT NULL AND deleted_at IS NULL GROUP BY recurring_document_id',
			[$companyId],
		);
		$out = [];
		foreach ($rows as $id => $count) {
			$out[(int) $id] = (int) $count;
		}
		return $out;
	}


	public function add(RecurringDocument $template): void
	{
		$this->em->persist($template);
	}


	public function remove(RecurringDocument $template): void
	{
		// vazbu dokladů nuluje cizí klíč (ON DELETE SET NULL); načtené doklady v paměti by po smazání odkazovaly na
		// odpojenou šablonu (i zamčené, které listener neměnnosti nedovolí měnit) – proto smazat hned a paměť vyčistit
		$this->em->remove($template);
		$this->em->flush();
		$this->em->clear();
	}
}
