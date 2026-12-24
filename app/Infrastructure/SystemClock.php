<?php

declare(strict_types=1);

namespace App\Infrastructure;


final class SystemClock implements TravellingClock
{
	private \DateTimeZone $timezone;

	private ?\DateTimeImmutable $travel = null;


	public function __construct(string $timezone = 'Europe/Prague')
	{
		$this->timezone = new \DateTimeZone($timezone);
	}


	public function now(): \DateTimeImmutable
	{
		return $this->travel ?? new \DateTimeImmutable('now', $this->timezone);
	}


	public function travelTo(?\DateTimeImmutable $now): void
	{
		$this->travel = $now?->setTimezone($this->timezone);
	}


	public function today(): \DateTimeImmutable
	{
		return $this->now()->setTime(0, 0);
	}
}
