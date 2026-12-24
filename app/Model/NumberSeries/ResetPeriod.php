<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;


enum ResetPeriod: string
{
	case Year = 'year';
	case Month = 'month';
	case Never = 'never';


	/** klíč období čítače z data dokladu: `2026`, `2026-03` nebo `all` */
	public function periodKey(\DateTimeImmutable $date): string
	{
		return match ($this) {
			self::Year => $date->format('Y'),
			self::Month => $date->format('Y-m'),
			self::Never => 'all',
		};
	}
}
