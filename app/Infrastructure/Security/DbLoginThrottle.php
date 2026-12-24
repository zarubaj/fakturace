<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Account\LoginThrottle;
use App\Model\Account\User;
use App\Model\Shared\Clock;
use Doctrine\DBAL\Connection;


/**
 * Pokusy v tabulce login_attempt. Nejdřív INSERT (autocommit, mimo transakci volajícího), pak počet pokusů
 * s ID ≤ vlastnímu v okně: z N souběžných požadavků tak projde nejvýš limit (dřív check-then-act).
 */
final class DbLoginThrottle implements LoginThrottle
{
	/** IP potvrzení heslem v přihlášené části (limit jen na e-mail) */
	private const NoIp = '-';


	public function __construct(
		private readonly Connection $connection,
		private readonly Clock $clock,
		private readonly int $attempts = 10,
		private readonly int $window = 900,
	) {
	}


	public function attempt(string $email, ?string $ip): ?int
	{
		$email = User::normalizeEmail($email);
		$now = $this->clock->now();
		$this->connection->insert('login_attempt', [
			'email' => $email,
			'ip' => $ip === null ? self::NoIp : substr($ip, 0, 45),
			'attempted_at' => $now->format('Y-m-d H:i:s'),
		]);
		$id = (int) $this->connection->lastInsertId();
		$since = $now->modify("-{$this->window} seconds")->format('Y-m-d H:i:s');
		$blocked = $this->count('email', $email, $id, $since) > $this->attempts
			|| ($ip !== null && $this->count('ip', substr($ip, 0, 45), $id, $since) > $this->attempts);
		if ($blocked) {
			$this->forget($id);
			return null;
		}
		// úklid starých záznamů
		$this->connection->executeStatement('DELETE FROM login_attempt WHERE attempted_at < ?', [$now->modify('-1 day')->format('Y-m-d H:i:s')]);
		return $id;
	}


	public function forget(int $attemptId): void
	{
		$this->connection->delete('login_attempt', ['id' => $attemptId]);
	}


	public function clear(string $email): void
	{
		$this->connection->executeStatement('DELETE FROM login_attempt WHERE email = ?', [User::normalizeEmail($email)]);
	}


	/** @param 'email'|'ip' $column */
	private function count(string $column, string $value, int $upToId, string $since): int
	{
		return (int) $this->connection->fetchOne(
			"SELECT COUNT(*) FROM login_attempt WHERE $column = ? AND id <= ? AND attempted_at > ?",
			[$value, $upToId, $since],
		);
	}
}
