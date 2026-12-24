<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Model\Tax\OtherIncome;


final readonly class OtherIncomeDto extends Dto
{
	public function __construct(
		/** employment_s6 | other_s10 */
		public string $kind,
		public string $label,
		public string $income,
		public string $expenses,
		public string $withheldTax,
		public bool $actualToDate,
	) {
	}


	public static function from(OtherIncome $o): self
	{
		$a = $o->toArray();
		return new self($a['kind'], $a['label'], $a['income'], $a['expenses'], $a['withheldTax'], $a['actualToDate']);
	}
}
