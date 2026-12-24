<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Shared\Transaction;
use Doctrine\ORM\EntityManagerInterface;


/**
 * Transakce s flush + commit. Při chybě rollback a vyčištění EntityManageru (entity v paměti mohou být
 * nekonzistentní); na rozdíl od wrapInTransaction EntityManager nezavírá, takže proces (testy, CLI) pokračuje.
 * Vnořené volání běží v transakci vnější.
 */
final class DoctrineTransaction implements Transaction
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function run(callable $callback): mixed
	{
		$connection = $this->em->getConnection();
		$nested = $connection->isTransactionActive();
		$connection->beginTransaction();
		try {
			$result = $callback();
			$this->em->flush();
			$connection->commit();
			return $result;
		} catch (\Throwable $e) {
			$connection->rollBack();
			if (!$nested) {
				$this->em->clear();
			}
			throw $e;
		}
	}


	public function flush(): void
	{
		$this->em->flush();
	}
}
