<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Application\Shared\Dto;


/** Subjekt z ARES ve tvaru polí firmy / kontaktu (formuláře je jen předvyplní). */
final readonly class RegistrySubjectDto extends Dto
{
	public function __construct(
		public string $ico,
		/** obchodní firma nebo jméno a příjmení */
		public string $name,
		/** individual (fyzická osoba) | legal_entity */
		public string $legalForm,
		public ?string $dic,
		public ?string $street,
		public ?string $city,
		public ?string $zip,
		public string $country,
		/** zápis v obchodním rejstříku (text na fakturu), jen u subjektů zapsaných ve veřejném rejstříku */
		public ?string $registryText,
		/** registrován k DPH (plátce) */
		public bool $vatRegistered,
		/** false = subjekt zanikl */
		public bool $active,
	) {
	}
}
