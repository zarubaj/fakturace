<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\Dto;


/** Doklad v podkladu kontrolního hlášení (oddíl A.4 / B.2 – nad limitem jednotlivě). */
final readonly class KhDocumentDto extends Dto
{
	public function __construct(
		public int $documentId,
		/** evidenční číslo dokladu (u přijatého číslo dodavatele) */
		public string $number,
		/** DIČ protistrany */
		public ?string $dic,
		/** DUZP */
		public string $date,
		public string $base,
		public string $vat,
		/** celkem vč. DPH v Kč (rozhoduje o oddílu) */
		public string $total,
	) {
	}
}
