<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Infrastructure\OAuth\CimdException;
use App\Infrastructure\OAuth\CimdFetcher;


final class FakeCimdFetcher implements CimdFetcher
{
	/** @var array<string, array<string, mixed>> */
	public array $documents = [];

	public int $fetches = 0;


	public function fetch(string $url): array
	{
		$this->fetches++;
		return $this->documents[$url] ?? throw new CimdException('404');
	}
}
