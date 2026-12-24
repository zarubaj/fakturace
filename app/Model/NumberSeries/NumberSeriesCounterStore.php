<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;


/**
 * Úložiště čítačů a kontrola obsazenosti čísel. Volá se uvnitř transakce vystavení:
 * lock() drží řádkový zámek čítače až do commitu, takže souběžná vystavení se seřadí.
 */
interface NumberSeriesCounterStore
{
	/** Zamkne čítač (SELECT … FOR UPDATE, chybějící založí s 0) a vrátí poslední přidělené pořadí. */
	public function lock(int $seriesId, string $periodKey): int;


	public function save(int $seriesId, string $periodKey, int $lastNumber): void;


	/** poslední pořadí bez zámku (náhled, nastavení řady); null = čítač období neexistuje */
	public function peek(int $seriesId, string $periodKey): ?int;


	/** @return array<string, int> period_key => last_number */
	public function counters(int $seriesId): array;


	/** je číslo v rámci firmy už použité na jiném dokladu? */
	public function isNumberTaken(int $companyId, string $number): bool;


	/** má řada přidělené číslo (na dokladu) v daném období? $sqlRegex z NumberFormat::periodSqlRegex(); null = kdykoli */
	public function hasAllocatedNumbers(int $seriesId, ?string $sqlRegex = null): bool;


	/** odkazuje na řadu nějaký doklad (i koncept)? */
	public function isUsedByDocuments(int $seriesId): bool;
}
