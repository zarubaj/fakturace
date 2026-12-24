<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\NumberSeries\NumberSeriesCounterStore;
use App\Model\Shared\Clock;
use Doctrine\DBAL\Connection;


/**
 * Čítače číselných řad přímo přes DBAL: SELECT … FOR UPDATE drží řádkový zámek do konce transakce vystavení,
 * takže dva souběžné požadavky dostanou po sobě jdoucí čísla. Chybějící řádek se vloží přes
 * INSERT … ON DUPLICATE KEY (souběžné vložení téhož období nespadne).
 */
final class DbalNumberSeriesCounterStore implements NumberSeriesCounterStore
{
	public function __construct(
		private readonly Connection $connection,
		private readonly Clock $clock,
	) {
	}


	public function lock(int $seriesId, string $periodKey): int
	{
		if (!$this->connection->isTransactionActive()) {
			throw new \LogicException('Zámek čítače číselné řady vyžaduje transakci.');
		}
		$now = $this->clock->now()->format('Y-m-d H:i:s');
		$this->connection->executeStatement(
			'INSERT INTO number_series_counter (number_series_id, period_key, last_number, created_at, updated_at)
			VALUES (?, ?, 0, ?, ?) ON DUPLICATE KEY UPDATE id = id',
			[$seriesId, $periodKey, $now, $now],
		);
		$last = $this->connection->fetchOne(
			'SELECT last_number FROM number_series_counter WHERE number_series_id = ? AND period_key = ? FOR UPDATE',
			[$seriesId, $periodKey],
		);
		return (int) $last;
	}


	public function save(int $seriesId, string $periodKey, int $lastNumber): void
	{
		$this->connection->executeStatement(
			'UPDATE number_series_counter SET last_number = ?, updated_at = ? WHERE number_series_id = ? AND period_key = ?',
			[$lastNumber, $this->clock->now()->format('Y-m-d H:i:s'), $seriesId, $periodKey],
		);
	}


	public function peek(int $seriesId, string $periodKey): ?int
	{
		$last = $this->connection->fetchOne(
			'SELECT last_number FROM number_series_counter WHERE number_series_id = ? AND period_key = ?',
			[$seriesId, $periodKey],
		);
		return $last === false ? null : (int) $last;
	}


	public function counters(int $seriesId): array
	{
		$rows = $this->connection->fetchAllKeyValue(
			'SELECT period_key, last_number FROM number_series_counter WHERE number_series_id = ? ORDER BY period_key DESC',
			[$seriesId],
		);
		return array_map(intval(...), array_combine(array_map(strval(...), array_keys($rows)), $rows));
	}


	public function isNumberTaken(int $companyId, string $number): bool
	{
		return (bool) $this->connection->fetchOne(
			'SELECT 1 FROM document WHERE company_id = ? AND number = ? LIMIT 1',
			[$companyId, $number],
		);
	}


	public function hasAllocatedNumbers(int $seriesId, ?string $sqlRegex = null): bool
	{
		$sql = 'SELECT 1 FROM document WHERE number_series_id = ? AND number IS NOT NULL';
		$params = [$seriesId];
		if ($sqlRegex !== null) {
			$sql .= ' AND REGEXP_LIKE(number, ?, \'c\')';
			$params[] = $sqlRegex;
		}
		return (bool) $this->connection->fetchOne($sql . ' LIMIT 1', $params);
	}


	public function isUsedByDocuments(int $seriesId): bool
	{
		return (bool) $this->connection->fetchOne('SELECT 1 FROM document WHERE number_series_id = ? LIMIT 1', [$seriesId]);
	}
}
