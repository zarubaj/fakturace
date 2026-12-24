<?php

declare(strict_types=1);

namespace App\Infrastructure;


/** Pevný (posouvatelný) čas pro testy a E2E (config/test.neon, config/e2e.neon). */
final class FixedClock implements TravellingClock
{
	private \DateTimeImmutable $now;

	/** čas před prvním travelTo() – travelTo(null) se k němu vrátí */
	private ?\DateTimeImmutable $home = null;


	public function __construct(string $now = '2026-03-01 12:00:00', string $timezone = 'Europe/Prague')
	{
		$this->now = new \DateTimeImmutable($now, new \DateTimeZone($timezone));
	}


	public function now(): \DateTimeImmutable
	{
		return $this->now;
	}


	public function today(): \DateTimeImmutable
	{
		return $this->now->setTime(0, 0);
	}


	public function set(string|\DateTimeImmutable $now): void
	{
		$this->now = is_string($now) ? new \DateTimeImmutable($now, $this->now->getTimezone()) : $now;
	}


	public function travelTo(?\DateTimeImmutable $now): void
	{
		if ($now === null) {
			$this->now = $this->home ?? $this->now;
			$this->home = null;
			return;
		}
		$this->home ??= $this->now;
		$this->now = $now->setTimezone($this->now->getTimezone());
	}
}
