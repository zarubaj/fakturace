<?php

declare(strict_types=1);

namespace App\Model\Document;


/** SHA-256 kanonického JSON (klíče setříděné rekurzivně, částky jako řetězce, bez floatů). */
final class ContentHash
{
	/** @param array<string, mixed> $data */
	public static function of(array $data): string
	{
		return hash('sha256', self::canonicalJson($data));
	}


	/** @param array<string, mixed> $data */
	public static function canonicalJson(array $data): string
	{
		return json_encode(self::sort($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	}


	private static function sort(mixed $value): mixed
	{
		if (!is_array($value)) {
			if (is_float($value)) {
				throw new \LogicException('Kanonický JSON dokladu nesmí obsahovat float.');
			}
			return $value;
		}
		if (!array_is_list($value)) {
			ksort($value, SORT_STRING);
		}
		return array_map(self::sort(...), $value);
	}
}
