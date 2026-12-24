<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


interface DocumentImportRepository
{
	public function add(DocumentImport $import): void;


	/** @return list<DocumentImport> posledních $limit dávek firmy od nejnovější */
	public function list(int $companyId, int $limit): array;


	/**
	 * Která z čísel už firma má u některého dokladu (deduplikace opakovaného importu).
	 * @param list<string> $numbers
	 * @return list<string>
	 */
	public function existingNumbers(int $companyId, array $numbers): array;


	/**
	 * Přijaté doklady (nesmazané) s daným číslem dodavatele – klíče „IČO dodavatele|číslo“ (bez IČO „|číslo“).
	 * @param list<string> $supplierNumbers
	 * @return list<string>
	 */
	public function existingSupplierNumbers(int $companyId, array $supplierNumbers): array;
}
