<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Model\Shared\Clock;
use App\Model\Shared\HasTimestamps;
use Doctrine\ORM\Event\OnFlushEventArgs;


/** created_at / updated_at z Clock pro nové a měněné entity. */
final class TimestampListener
{
	public function __construct(
		private readonly Clock $clock,
	) {
	}


	public function onFlush(OnFlushEventArgs $args): void
	{
		$em = $args->getObjectManager();
		$uow = $em->getUnitOfWork();
		$now = $this->clock->now();
		foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates()] as $entity) {
			if ($entity instanceof HasTimestamps) {
				$entity->touch($now);
				$uow->recomputeSingleEntityChangeSet($em->getClassMetadata($entity::class), $entity);
			}
		}
	}
}
