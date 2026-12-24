<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Model\Shared\DomainError;


/** Chybějící oprávnění (scope tokenu) – adaptéry → 403. */
final class Forbidden extends DomainError
{
}
