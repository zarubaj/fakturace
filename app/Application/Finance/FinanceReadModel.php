<?php

declare(strict_types=1);

namespace App\Application\Finance;


/**
 * Čtení podkladů peněžního deníku a statistik přímým SQL (Infrastructure\Persistence\DbalFinanceReadModel).
 * Částky jako řetězce, data YYYY-MM-DD.
 */
interface FinanceReadModel
{
	/**
	 * úhrady vydaných i přijatých zaevidovaných dokladů (nesmazaných) s datem úhrady v období
	 * @return list<array{paymentId: int, paidOn: string, nativeAmount: string, documentId: int, direction: string, number: ?string,
	 *     supplierNumber: ?string, party: string, categoryId: ?int, taxDeductible: ?bool, bankAccountId: ?int, bankAccountName: ?string,
	 *     description: string}>
	 */
	public function payments(int $companyId, string $from, string $to, ?int $bankAccountId): array;


	/**
	 * váhy kategorií položek dokladů (částka s DPH) pro rozpočítání úhrady; kategorie položky, jinak hlavičky
	 * @param list<int> $documentIds
	 * @return array<int, list<array{categoryId: ?int, amount: string}>>
	 */
	public function itemWeights(array $documentIds): array;


	/**
	 * bankovní pohyby bez dokladu v období: zařazené (category_id) i nezařazené (k zařazení)
	 * @return list<array{transactionId: int, bookedOn: string, amount: string, currency: string, categoryId: ?int, matchStatus: string,
	 *     counterparty: ?string, message: ?string, note: ?string, bankAccountId: int, bankAccountName: string}>
	 */
	public function transactions(int $companyId, string $from, string $to, ?int $bankAccountId): array;
}
