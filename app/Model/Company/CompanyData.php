<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Shared\Address;


/** Editovatelné údaje firmy (UpdateCompanySettings). */
final readonly class CompanyData
{
	public function __construct(
		public string $name,
		public LegalForm $legalForm,
		public ?string $ico,
		public ?string $dic,
		public Address $address,
		public string $registryText,
		public ?string $email,
		public ?string $phone,
		public ?string $web,
		public int $defaultDueDays,
		public string $defaultNoteBefore,
		public string $defaultNoteFooter,
	) {
	}
}
