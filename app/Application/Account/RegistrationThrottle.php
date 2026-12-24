<?php

declare(strict_types=1);

namespace App\Application\Account;


/** Rate limit veřejné registrace: počet založených účtů z jedné IP za okno (implementace v Infrastructure\Security). */
interface RegistrationThrottle
{
	public function isBlocked(string $ip): bool;


	public function record(string $ip): void;
}
