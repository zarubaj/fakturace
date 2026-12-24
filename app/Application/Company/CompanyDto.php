<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\Dto;
use App\Model\Company\Company;


final readonly class CompanyDto extends Dto
{
	public function __construct(
		public int $id,
		public string $name,
		public string $legalForm,
		public ?string $ico,
		public ?string $dic,
		public string $street,
		public string $city,
		public string $zip,
		public string $country,
		public string $registryText,
		public ?string $email,
		public ?string $phone,
		public ?string $web,
		public int $defaultDueDays,
		public string $defaultCurrency,
		public string $defaultNoteBefore,
		public string $defaultNoteFooter,
		/** výchozí kategorie vydaných faktur */
		public ?int $defaultIncomeCategoryId = null,
		/** výchozí kategorie účtenek a přijatých dokladů */
		public ?int $defaultExpenseCategoryId = null,
		/** automatické párování plateb kartou bez VS */
		public bool $bankCardAutoMatch = true,
		/** po úplné úhradě výzvy k úhradě automaticky vystavit fakturu */
		public bool $proformaAutoInvoice = true,
		/** automaticky vystavenou fakturu z výzvy hned odeslat e-mailem */
		public bool $proformaAutoSendInvoice = false,
		/** firma má logo do hlavičky PDF (stažení get_company_logo) */
		public bool $hasLogo = false,
		/** velikost loga v PDF: small | medium | large */
		public string $logoSize = 'large',
	) {
	}


	public static function from(Company $c): self
	{
		$a = $c->getAddress();
		return new self(
			$c->getId(), $c->getName(), $c->getLegalForm()->value, $c->getIco(), $c->getDic(),
			$a->street, $a->city, $a->zip, $a->country, $c->getRegistryText(), $c->getEmail(), $c->getPhone(), $c->getWeb(),
			$c->getDefaultDueDays(), $c->getDefaultCurrency(), $c->getDefaultNoteBefore(), $c->getDefaultNoteFooter(),
			$c->getDefaultIncomeCategory()?->getId(), $c->getDefaultExpenseCategory()?->getId(), $c->isBankCardAutoMatch(), $c->isProformaAutoInvoice(), $c->isProformaAutoSendInvoice(),
			$c->getLogo() !== null, $c->getLogoSize()->value,
		);
	}
}
