<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Company\Company;


/** Stav firmy vůči DPH k datu (režim dokladů s tímto DUZP). */
final readonly class VatStatusDto extends Dto
{
	public function __construct(
		public string $date,
		/** none = neplátce, identified = identifikovaná osoba, payer = plátce DPH */
		public string $status,
		public ?string $dic,
		/** month | quarter (jen plátce) */
		public ?string $taxPeriod,
		/** id platné registrace */
		public ?int $registrationId,
		/** začátek a konec platné registrace */
		public ?string $validFrom,
		public ?string $validTo,
		/** nejbližší budoucí změna stavu (začátek další registrace nebo den po konci platné) */
		public ?string $nextChange,
		public ?string $nextStatus,
	) {
	}


	public static function at(Company $company, \DateTimeImmutable $day): self
	{
		$day = $day->setTime(0, 0);
		$current = $company->vatRegistrationAt($day);
		$next = null;
		if ($current?->getValidTo() !== null) {
			$next = $current->getValidTo()->modify('+1 day');
		} elseif ($current === null) {
			foreach ($company->getVatRegistrations() as $registration) {
				if ($registration->getValidFrom() > $day) {
					$next = $registration->getValidFrom();
					break;
				}
			}
		}
		return new self(
			(string) Formats::date($day),
			$company->vatStatusAt($day)->value,
			$current?->getDic() ?? $company->getDic(),
			$current?->getTaxPeriod()?->value,
			$current?->getId(),
			Formats::date($current?->getValidFrom()),
			Formats::date($current?->getValidTo()),
			Formats::date($next),
			$next === null ? null : $company->vatStatusAt($next)->value,
		);
	}
}
