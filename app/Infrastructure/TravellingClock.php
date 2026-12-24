<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Model\Shared\Clock;


/**
 * Hodiny, které jde dočasně posunout jinam (ukázková data s historií – app:seed). Posun platí pro celý
 * kontejner: vystavení, platby, created_at i audit dostanou čas „tehdy“, takže historie je konzistentní.
 */
interface TravellingClock extends Clock
{
	/** null = zpět na běžný čas */
	public function travelTo(?\DateTimeImmutable $now): void;
}
