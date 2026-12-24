<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Model\Shared\DomainError;


/** Registr plátců DPH (Finanční správa, webová služba rozhraniCRPDPH) – implementace v Infrastructure, v testech pevná data. */
interface VatPayerRegistry
{
	/**
	 * @param string $dic DIČ s prefixem CZ
	 * @return VatSubjectDto i nenalezený subjekt (type not_found)
	 * @throws DomainError vat_registry.unavailable (registr neodpovídá)
	 */
	public function findByDic(string $dic): VatSubjectDto;
}
