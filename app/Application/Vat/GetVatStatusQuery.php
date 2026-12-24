<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Shared\Clock;


/** Stav vůči DPH k datu (výchozí dnes) – podle něj se řídí režim dokladů s tímto DUZP. */
final class GetVatStatusQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input date */
	public function handle(TenantContext $ctx, array $input = []): VatStatusDto
	{
		$ctx->requireScope('settings:read');
		$v = InputValidator::validate(VatInputs::status(), $input);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return VatStatusDto::at($company, VatRegistrationMapper::date($v['date'] ?? null, 'date') ?? $this->clock->today());
	}
}
