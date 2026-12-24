<?php

declare(strict_types=1);

namespace App\Model\Shared;

use Doctrine\ORM\Mapping as ORM;


/** created_at / updated_at – nastavuje Infrastructure\Doctrine\TimestampListener z Clock. */
trait Timestamps
{
	#[ORM\Column(type: 'datetime_immutable')]
	private \DateTimeImmutable $createdAt;

	#[ORM\Column(type: 'datetime_immutable')]
	private \DateTimeImmutable $updatedAt;


	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}


	public function getUpdatedAt(): \DateTimeImmutable
	{
		return $this->updatedAt;
	}


	public function touch(\DateTimeImmutable $now): void
	{
		if (!isset($this->createdAt)) {
			$this->createdAt = $now;
		}
		$this->updatedAt = $now;
	}
}
