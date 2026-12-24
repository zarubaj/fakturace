<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;


enum ClientKind: string
{
	/** ručně registrovaný v Nastavení → Aplikace */
	case Registered = 'registered';
	/** Client ID Metadata Document – client_id je HTTPS URL s JSON metadaty */
	case Cimd = 'cimd';
}
