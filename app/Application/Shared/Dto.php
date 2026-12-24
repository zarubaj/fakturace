<?php

declare(strict_types=1);

namespace App\Application\Shared;


/**
 * Výstup aplikační služby: jen veřejné readonly vlastnosti se skaláry (částky a data jako řetězce),
 * vnořenými DTO a seznamy (#[ListOf]). Adaptéry je jen serializují (toArray), OpenAPI se z nich generuje reflexí.
 */
abstract readonly class Dto
{
	/** @return array<string, mixed> */
	public function toArray(): array
	{
		return self::export(get_object_vars($this));
	}


	/**
	 * @param array<mixed> $values
	 * @return array<mixed>
	 */
	private static function export(array $values): array
	{
		foreach ($values as $key => $value) {
			if ($value instanceof self) {
				$values[$key] = $value->toArray();
			} elseif (is_array($value)) {
				$values[$key] = self::export($value);
			}
		}
		return $values;
	}
}
