<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Shared\DomainError;


/** Činnost po měsících roku (12 × main / side / none). */
final readonly class ActivityMonths
{
	/** @param list<ActivityType> $months index 0 = leden */
	private function __construct(
		private array $months,
	) {
	}


	public static function wholeYear(ActivityType $type = ActivityType::Main): self
	{
		return new self(array_fill(0, 12, $type));
	}


	/** @param array<mixed> $values */
	public static function fromArray(array $values): self
	{
		$values = array_values($values);
		if (count($values) !== 12) {
			throw new DomainError('tax.activity_months.count');
		}
		return new self(array_map(static fn(mixed $v): ActivityType => $v instanceof ActivityType ? $v : ActivityType::from((string) $v), $values));
	}


	/** @param int $month 1–12 */
	public function at(int $month): ActivityType
	{
		return $this->months[$month - 1];
	}


	/** počet měsíců daného druhu v lednu až $upTo */
	public function count(ActivityType $type, int $upTo = 12): int
	{
		return count(array_filter(array_slice($this->months, 0, $upTo), static fn(ActivityType $t): bool => $t === $type));
	}


	public function has(ActivityType $type, int $upTo = 12): bool
	{
		return $this->count($type, $upTo) > 0;
	}


	/** @return list<string> */
	public function toArray(): array
	{
		return array_map(static fn(ActivityType $t): string => $t->value, $this->months);
	}
}
