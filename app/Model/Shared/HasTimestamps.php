<?php

declare(strict_types=1);

namespace App\Model\Shared;


interface HasTimestamps
{
	public function touch(\DateTimeImmutable $now): void;
}
