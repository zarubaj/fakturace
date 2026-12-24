<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;
use App\Model\NumberSeries\NumberSeries;


final readonly class NumberSeriesDto extends Dto
{
	/** @param list<CounterDto> $counters */
	public function __construct(
		public int $id,
		public string $documentType,
		public string $code,
		public string $name,
		public string $format,
		public string $resetPeriod,
		public bool $isDefault,
		public bool $active,
		/** má řada přidělená čísla (pak nelze změnit formát ani smazat) */
		public bool $hasNumbers,
		/** náhled příštího čísla k dnešnímu datu (bez rezervace) */
		public ?string $nextNumber,
		#[ListOf(CounterDto::class)]
		public array $counters,
		/** issued = vydané, received = přijaté doklady */
		public string $direction = 'issued',
	) {
	}


	/** @param array<string, int> $counters */
	public static function from(NumberSeries $s, bool $hasNumbers, ?string $nextNumber, array $counters): self
	{
		$list = [];
		foreach ($counters as $period => $last) {
			$list[] = new CounterDto((string) $period, $last);
		}
		return new self(
			$s->getId(), $s->getDocumentType()->value, $s->getCode(), $s->getName(), $s->getFormat(),
			$s->getResetPeriod()->value, $s->isDefault(), $s->isActive(), $hasNumbers, $nextNumber, $list, $s->getDirection()->value,
		);
	}
}
