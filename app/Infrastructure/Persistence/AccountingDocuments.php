<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Document\DocumentType;


/**
 * Jediné místo podmínky „účetní doklad“ pro reportové SQL (ADR 0008): účetní typ (ne výzva k úhradě, nabídka,
 * objednávka), ne koncept, ne smazaný. Reporty ji nesmí psát ručně – test „výzvy mimo reporty“
 * (tests/Integration/NonAccountingDocumentsTest.phpt) hlídá, že do nich výzva ani její platby neproniknou.
 */
final class AccountingDocuments
{
	/** SQL podmínka nad aliasem tabulky `document` (hodnoty typů jsou konstanty z enumu, ne vstup) */
	public static function condition(string $alias): string
	{
		$types = implode(', ', array_map(static fn(string $t): string => "'" . $t . "'", DocumentType::accountingValues()));
		return "$alias.type IN ($types) AND $alias.status <> 'draft' AND $alias.deleted_at IS NULL";
	}


	/**
	 * Podíl úhrady, který je příjmem / výdajem daňové evidence: vydaný doklad s DPH
	 * jen základ (subtotal / total), přijatý doklad s nárokem na odpočet bez odpočitatelné daně (u poměrného odpočtu
	 * jen jeho část; samovyměření má total = základ). Neplátce a doklady bez DPH celá částka.
	 */
	public static function taxBaseRatio(string $alias): string
	{
		return "CASE
			WHEN $alias.direction = 'issued' AND $alias.vat_mode = 'with_vat' AND $alias.total_amount <> 0 THEN $alias.subtotal_amount / $alias.total_amount
			WHEN $alias.direction = 'received' AND $alias.vat_deductible = 1 AND $alias.reverse_charge = 0 AND $alias.total_amount <> 0
				THEN ($alias.total_amount - $alias.vat_total_amount * $alias.vat_deduction_ratio / 100) / $alias.total_amount
			ELSE 1 END";
	}
}
