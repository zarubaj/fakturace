<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Model\NumberSeries\NumberAllocator;
use App\Model\NumberSeries\NumberSeries;
use App\Model\NumberSeries\NumberSeriesCounterStore;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/** Sestavení NumberSeriesDto (čítače, náhled příštího čísla). */
final class NumberSeriesReader
{
	public function __construct(
		private readonly NumberSeriesCounterStore $store,
		private readonly NumberAllocator $allocator,
		private readonly Clock $clock,
	) {
	}


	public function dto(NumberSeries $series): NumberSeriesDto
	{
		try {
			$next = $series->isActive() ? $this->allocator->preview($series, $this->clock->today()) : null;
		} catch (DomainError) {
			$next = null;
		}
		return NumberSeriesDto::from(
			$series,
			$this->store->hasAllocatedNumbers($series->getId()),
			$next,
			$this->store->counters($series->getId()),
		);
	}
}
