<?php

declare(strict_types=1);

namespace App\Infrastructure\Network;


/** Odchozí spojení odmítnuté OutboundGuard (privátní / vyhrazená síť, nepřeložitelný host). */
final class OutboundBlocked extends \RuntimeException
{
}
