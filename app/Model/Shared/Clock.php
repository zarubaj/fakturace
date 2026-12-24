<?php

declare(strict_types=1);

namespace App\Model\Shared;


/** Jediný zdroj času v doméně a aplikaci (implementace v Infrastructure, v testech pevný čas). */
interface Clock
{
	public function now(): \DateTimeImmutable;


	/** dnešní datum (půlnoc v časové zóně aplikace) */
	public function today(): \DateTimeImmutable;
}
