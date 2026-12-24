<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Application\Registry\VatPayerRegistry;
use App\Application\Registry\VatSubjectDto;
use App\Infrastructure\Registry\VatSubjectXmlMapper;
use App\Model\Shared\DomainError;


/**
 * Registr plátců DPH v testech a E2E: odpovědi z tests/Fixtures/vat-registry/<číslice DIČ>.xml (skutečný tvar SOAP),
 * jiné DIČ = nenalezeno, CZ11111119 = registr nedostupný.
 */
final class FixtureVatPayerRegistry implements VatPayerRegistry
{
	public const string UnavailableDic = 'CZ11111119';

	public int $lookups = 0;


	public function __construct(
		private readonly string $dir,
		private readonly VatSubjectXmlMapper $mapper,
	) {
	}


	public function findByDic(string $dic): VatSubjectDto
	{
		$this->lookups++;
		$dic = strtoupper($dic);
		if ($dic === self::UnavailableDic) {
			throw new DomainError('vat_registry.unavailable');
		}
		$file = $this->dir . '/' . substr($dic, 2) . '.xml';
		if (!str_starts_with($dic, 'CZ') || !is_file($file)) {
			return new VatSubjectDto($dic, 'not_found', false, null, null, null, []);
		}
		return $this->mapper->map((string) file_get_contents($file), $dic);
	}
}
