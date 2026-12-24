<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\FieldError;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\Company;
use App\Model\Document\DocumentRepository;


/**
 * Kolize registrace s vystavenými doklady: po změně intervalů nesmí žádná vystavená
 * faktura ani opravný doklad změnit režim (plátce / neplátce k DUZP). Volá se po úpravě entity v transakci –
 * výjimka změnu zahodí; uživatel nejdřív opraví doklady, nebo zvolí jiné datum.
 */
final class VatRegistrationGuard
{
	public const int ListedDocuments = 10;


	public function __construct(
		private readonly DocumentRepository $documents,
	) {
	}


	/** @throws ValidationFailed vat_registration.conflicts_documents (pole validFrom) */
	public function assertNoConflicts(Company $company, string $field = 'validFrom'): void
	{
		$conflicts = [];
		foreach ($this->documents->issuedVatSnapshots($company->getId()) as $doc) {
			if ($company->vatStatusAt($doc['date'])->isPayer() !== $doc['vatPayer']) {
				$conflicts[] = $doc['number'] . ' (' . $doc['date']->format('j. n. Y') . ')';
			}
		}
		if ($conflicts !== []) {
			$more = count($conflicts) - self::ListedDocuments;
			throw new ValidationFailed([new FieldError($field, 'vat_registration.conflicts_documents', [
				'documents' => implode(', ', array_slice($conflicts, 0, self::ListedDocuments)) . ($more > 0 ? " a další ($more)" : ''),
				'count' => count($conflicts),
			])]);
		}
	}


	/** @throws ValidationFailed vat_registration.has_documents – smazat jde jen interval bez vystavených dokladů */
	public function assertNoDocumentsIn(Company $company, \DateTimeImmutable $from, ?\DateTimeImmutable $to): void
	{
		$docs = $this->documents->issuedVatSnapshots($company->getId(), $from, $to);
		if ($docs !== []) {
			throw ValidationFailed::field('id', 'vat_registration.has_documents', [
				'documents' => implode(', ', array_map(static fn(array $d): string => $d['number'], array_slice($docs, 0, self::ListedDocuments))),
				'count' => count($docs),
			]);
		}
	}
}
