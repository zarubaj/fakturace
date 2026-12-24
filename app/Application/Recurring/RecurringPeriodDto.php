<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Shared\Dto;


/** jedno příští období šablony v náhledu: kdy se vystaví a jak bude vypadat první položka */
final readonly class RecurringPeriodDto extends Dto
{
	public function __construct(
		public string $periodFrom,
		public string $periodTo,
		public string $issueOn,
		public string $firstItem,
	) {
	}
}
