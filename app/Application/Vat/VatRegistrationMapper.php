<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Company\CompanyMapper;
use App\Application\Shared\Formats;
use App\Model\Company\TaxPeriod;
use App\Model\Company\VatRegistrationData;
use App\Model\Company\VatStatus;


/** Validovaný vstup registrace k DPH → doménová data. */
final class VatRegistrationMapper
{
	/** @param array<string, mixed> $v */
	public static function data(array $v): VatRegistrationData
	{
		$status = VatStatus::from(CompanyMapper::str($v['status']));
		$period = CompanyMapper::strOrNull($v['taxPeriod'] ?? null);
		return new VatRegistrationData(
			status: $status,
			validFrom: Formats::parseDate(CompanyMapper::str($v['validFrom']), 'validFrom'),
			validTo: self::date($v['validTo'] ?? null, 'validTo'),
			dic: CompanyMapper::str($v['dic']),
			taxPeriod: $status === VatStatus::Payer && $period !== null ? TaxPeriod::from($period) : null,
			note: CompanyMapper::strOrNull($v['note'] ?? null) ?? '',
		);
	}


	public static function date(mixed $value, string $field): ?\DateTimeImmutable
	{
		$value = CompanyMapper::strOrNull($value);
		return $value === null ? null : Formats::parseDate($value, $field);
	}
}
