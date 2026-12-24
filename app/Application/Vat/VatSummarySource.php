<?php

declare(strict_types=1);

namespace App\Application\Vat;


/**
 * Data přehledu DPH za období (implementace SQL v Infrastructure): částky v Kč jako řetězce „1234.50“.
 * Vydané účetní doklady (faktury, opravné doklady; ne storna, koncepty, smazané) podle DUZP; přijaté doklady podle
 * období odpočtu (vat_deduction_period).
 */
interface VatSummarySource
{
	/** @return list<array{rate: string, base: string, vat: string}> výstup s DPH po sazbách */
	public function outputsByRate(int $companyId, string $from, string $to): array;


	/** @return array<string, string> režim → základ (reverse_charge, eu_reverse_charge, outside_scope, exempt) */
	public function outputsByMode(int $companyId, string $from, string $to): array;


	/** @return list<array{dic: string, name: string, value: string}> služby do EU po odběratelích (souhrnné hlášení) */
	public function euServices(int $companyId, string $from, string $to): array;


	/** @return list<array{id: int, number: string, dic: ?string, date: string, rate: string, base: string, vat: string, total: string}> vydané doklady s DPH po sazbách (total = doklad vč. DPH v Kč) */
	public function issuedVatDocuments(int $companyId, string $from, string $to): array;


	/**
	 * @param list<string> $months období odpočtu YYYY-MM
	 * @return list<array{id: int, number: string, supplierNumber: ?string, dic: ?string, date: string, rate: string, base: string, vat: string, deductible: string, reverseCharge: bool, total: string}>
	 *         přijaté doklady s DPH po sazbách (deductible = uplatněný odpočet po poměru)
	 */
	public function receivedVatLines(int $companyId, array $months): array;
}
