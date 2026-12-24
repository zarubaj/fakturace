<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/**
 * Přehled DPH za zdaňovací období – minimální podklad pro přiznání, kontrolní
 * a souhrnné hlášení, ne podání. Čísla řádků přiznání jsou orientační odkazy. Částky v Kč.
 */
final readonly class VatSummaryReportDto extends Dto
{
	/**
	 * @param list<VatLineDto> $outputs
	 * @param list<VatLineDto> $selfAssessed
	 * @param list<VatLineDto> $deductions
	 * @param list<EuSalesLineDto> $euSales
	 * @param list<KhDocumentDto> $khA4
	 * @param list<VatLineDto> $khA5
	 * @param list<KhDocumentDto> $khB2
	 * @param list<VatLineDto> $khB3
	 */
	public function __construct(
		/** YYYY-MM nebo YYYY-Qn */
		public string $period,
		public string $from,
		public string $to,
		/** stav firmy na konci období: none | identified | payer */
		public string $status,
		/** zdaňovací období registrace: month | quarter */
		public ?string $taxPeriod,
		/** ř. 1, 2 (3) – tuzemská zdanitelná plnění po sazbách */
		#[ListOf(VatLineDto::class)]
		public array $outputs,
		/** ř. 25 – přenesení daňové povinnosti v tuzemsku (dodavatel) */
		public string $reverseChargeDomestic,
		/** ř. 21 – poskytnutí služeb do jiného členského státu */
		public string $euServices,
		/** ř. 26 – plnění s místem plnění mimo tuzemsko */
		public string $outsideScope,
		/** ř. 50 – osvobozená plnění */
		public string $exempt,
		/** ř. 5–13 – samovyměření (přijaté služby ze zahraničí, tuzemské přenesení) */
		#[ListOf(VatLineDto::class)]
		public array $selfAssessed,
		/** ř. 40–44 – odpočet po sazbách (po poměru) */
		#[ListOf(VatLineDto::class)]
		public array $deductions,
		public string $outputVat,
		public string $deductionVat,
		/** daňová povinnost (kladná) nebo nadměrný odpočet (záporný) */
		public string $result,
		#[ListOf(EuSalesLineDto::class)]
		public array $euSales,
		/** kontrolní hlášení A.4 – vydané doklady nad limitem s DIČ odběratele */
		#[ListOf(KhDocumentDto::class)]
		public array $khA4,
		/** A.5 – ostatní vydané doklady souhrnně po sazbách */
		#[ListOf(VatLineDto::class)]
		public array $khA5,
		/** B.2 – přijaté doklady nad limitem */
		#[ListOf(KhDocumentDto::class)]
		public array $khB2,
		/** B.3 – ostatní přijaté souhrnně */
		#[ListOf(VatLineDto::class)]
		public array $khB3,
		/** hranice kontrolního hlášení vč. DPH */
		public string $khThreshold,
	) {
	}
}
