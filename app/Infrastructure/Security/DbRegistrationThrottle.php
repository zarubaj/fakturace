<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Account\RegistrationThrottle;
use App\Model\Shared\Clock;
use Doctrine\DBAL\Connection;


/** Nejvýše $attempts registrací z jedné IP za $window sekund (parametr registrationThrottle). */
final class DbRegistrationThrottle implements RegistrationThrottle
{
	public function __construct(
		private readonly Connection $connection,
		private readonly Clock $clock,
		private readonly int $attempts = 5,
		private readonly int $window = 3600,
	) {
	}


	public function isBlocked(string $ip): bool
	{
		$since = $this->clock->now()->modify("-{$this->window} seconds")->format('Y-m-d H:i:s');
		$count = (int) $this->connection->fetchOne(
			'SELECT COUNT(*) FROM registration_attempt WHERE ip = ? AND attempted_at > ?',
			[substr($ip, 0, 45), $since],
		);
		return $count >= $this->attempts;
	}


	public function record(string $ip): void
	{
		$this->connection->insert('registration_attempt', [
			'ip' => substr($ip, 0, 45),
			'attempted_at' => $this->clock->now()->format('Y-m-d H:i:s'),
		]);
		// úklid starých záznamů
		$this->connection->executeStatement(
			'DELETE FROM registration_attempt WHERE attempted_at < ?',
			[$this->clock->now()->modify("-{$this->window} seconds")->modify('-1 day')->format('Y-m-d H:i:s')],
		);
	}
}
