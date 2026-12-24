<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;


/** Stažení Client ID Metadata Document (v testech nahrazeno pevnými dokumenty). */
interface CimdFetcher
{
	/**
	 * @return array<string, mixed>
	 * @throws CimdException
	 */
	public function fetch(string $url): array;
}
