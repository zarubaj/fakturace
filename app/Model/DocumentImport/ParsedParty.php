<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/** Strana dokladu ze zdrojového souboru; neznámé údaje jsou null / prázdné. */
final readonly class ParsedParty
{
	public function __construct(
		public string $name,
		public ?string $ico = null,
		public ?string $dic = null,
		public string $street = '',
		public string $city = '',
		public string $zip = '',
		public string $country = 'CZ',
		public ?string $email = null,
		public ?string $phone = null,
	) {
	}
}
