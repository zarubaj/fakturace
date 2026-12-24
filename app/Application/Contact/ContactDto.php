<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;
use App\Model\Contact\Contact;


final readonly class ContactDto extends Dto
{
	public function __construct(
		public int $id,
		public string $name,
		public ?string $ico,
		public ?string $dic,
		public string $street,
		public string $city,
		public string $zip,
		public string $country,
		public ?string $email,
		/** @var list<string> fakturační e-maily; prázdné = používá se email */
		#[ListOf('string')]
		public array $billingEmails,
		public ?string $phone,
		public ?int $defaultDueDays,
		public string $note,
		public bool $active,
		/** @var list<ContactBankAccountDto> výchozí první */
		#[ListOf(ContactBankAccountDto::class)]
		public array $bankAccounts = [],
		/** plátce DPH; null = neznámo */
		public ?bool $vatPayer = null,
		/** nespolehlivý plátce podle Registru plátců DPH; null = neověřeno */
		public ?bool $vatUnreliable = null,
		public ?string $vatCheckedAt = null,
	) {
	}


	public static function from(Contact $c): self
	{
		$a = $c->getAddress();
		return new self(
			$c->getId(), $c->getName(), $c->getIco(), $c->getDic(), $a->street, $a->city, $a->zip, $a->country,
			$c->getEmail(), $c->getBillingEmails(), $c->getPhone(), $c->getDefaultDueDays(), $c->getNote(), $c->isActive(),
			array_map(ContactBankAccountDto::from(...), $c->getBankAccounts()),
			$c->isVatPayer(), $c->isVatUnreliable(), \App\Application\Shared\Formats::dateTime($c->getVatCheckedAt()),
		);
	}
}
