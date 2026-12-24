<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Model\NumberSeries\NumberSeriesCounterStore;


/** Čítače v paměti pro jednotkové testy NumberAllocator. */
final class InMemoryCounterStore implements NumberSeriesCounterStore
{
	/** @var array<int, array<string, int>> */
	public array $counters = [];

	/** @var array<int, list<string>> company => čísla dokladů */
	public array $numbers = [];


	public function lock(int $seriesId, string $periodKey): int
	{
		return $this->counters[$seriesId][$periodKey] ??= 0;
	}


	public function save(int $seriesId, string $periodKey, int $lastNumber): void
	{
		$this->counters[$seriesId][$periodKey] = $lastNumber;
	}


	public function peek(int $seriesId, string $periodKey): ?int
	{
		return $this->counters[$seriesId][$periodKey] ?? null;
	}


	public function counters(int $seriesId): array
	{
		return $this->counters[$seriesId] ?? [];
	}


	public function isNumberTaken(int $companyId, string $number): bool
	{
		return in_array($number, $this->numbers[$companyId] ?? [], true);
	}


	public function hasAllocatedNumbers(int $seriesId, ?string $sqlRegex = null): bool
	{
		foreach ($this->numbers as $numbers) {
			foreach ($numbers as $number) {
				if ($sqlRegex === null || preg_match('~' . $sqlRegex . '~', $number)) {
					return true;
				}
			}
		}
		return false;
	}


	public function isUsedByDocuments(int $seriesId): bool
	{
		return $this->hasAllocatedNumbers($seriesId);
	}
}
