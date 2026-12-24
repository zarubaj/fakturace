<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Registrace k DPH firmy (od nejstarší) a stav k dnešku. */
final readonly class VatRegistrationsDto extends Dto
{
	/** @param list<VatRegistrationDto> $registrations */
	public function __construct(
		public VatStatusDto $current,
		#[ListOf(VatRegistrationDto::class)]
		public array $registrations,
		/**
		 * ověření DIČ právě uložené registrace platné dnes v Registru plátců DPH: confirmed | not_found (nový plátce se
		 * v registru objeví se zpožděním) | different_type (registr vede jiný stav) | unavailable; null = neověřováno
		 */
		public ?string $registryCheck = null,
	) {
	}
}
