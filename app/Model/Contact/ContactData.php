<?php

declare(strict_types=1);

namespace App\Model\Contact;

use App\Model\Shared\Address;


final readonly class ContactData
{
	public function __construct(
		public string $name,
		public ?string $ico,
		public ?string $dic,
		public Address $address,
		public ?string $email,
		public ?string $phone,
		public ?int $defaultDueDays,
		public string $note = '',
		/** @var list<string> fakturační e-maily; prázdné = $email */
		public array $billingEmails = [],
		/** @var list<ContactBankAccountData>|null bankovní účty; null = beze změny */
		public ?array $bankAccounts = null,
		/** plátce DPH; null = neměnit (ověření v registru ho nastaví samo) */
		public ?bool $vatPayer = null,
	) {
	}
}
