<?php

declare(strict_types=1);

namespace App\Application\Schema;

use Nette\Schema\Expect;
use Nette\Schema\Schema;


/** Továrna tvarů vstupu (viz Shape). */
final class S
{
	public static function string(int $maxLength = 255): ScalarShape
	{
		return new ScalarShape('string', ['maxLength' => $maxLength]);
	}


	public static function text(): ScalarShape
	{
		return new ScalarShape('string', ['maxLength' => 65535]);
	}


	/** dlouhý text (LONGTEXT) – velikost omezuje jen datový typ; limit tu brání zneužití vstupu */
	public static function longText(): ScalarShape
	{
		return new ScalarShape('string', ['maxLength' => 16 * 1024 * 1024]);
	}


	/** obsah souboru v base64 (limit velikosti po dekódování hlídá služba) */
	public static function base64(int $maxBytes): ScalarShape
	{
		return new ScalarShape('string', ['maxLength' => (int) ceil($maxBytes / 3) * 4 + 4, 'contentEncoding' => 'base64']);
	}


	public static function int(?int $min = null, ?int $max = null): ScalarShape
	{
		return new ScalarShape('int', array_filter(['minimum' => $min, 'maximum' => $max], static fn($v) => $v !== null));
	}


	public static function id(): ScalarShape
	{
		return self::int(1);
	}


	public static function bool(): ScalarShape
	{
		return new ScalarShape('bool', []);
	}


	/** desetinné číslo jako řetězec („1234.50“, bez floatu); desetinnou čárku normalizuje adaptér */
	public static function decimal(int $scale = 2, bool $allowNegative = false): ScalarShape
	{
		return new ScalarShape('string', ['pattern' => '^' . ($allowNegative ? '-?' : '') . '\d{1,12}(\.\d{1,' . $scale . '})?$']);
	}


	/** datum ISO 8601 (YYYY-MM-DD) */
	public static function date(): ScalarShape
	{
		return new ScalarShape('string', ['pattern' => '^\d{4}-\d{2}-\d{2}$', 'format' => 'date']);
	}


	public static function pattern(string $pattern, int $maxLength = 255): ScalarShape
	{
		return new ScalarShape('string', ['pattern' => $pattern, 'maxLength' => $maxLength]);
	}


	/** @param list<string> $values */
	public static function enum(array $values): ScalarShape
	{
		return new ScalarShape('string', ['enum' => $values]);
	}


	public static function email(): ScalarShape
	{
		return new ScalarShape('string', ['maxLength' => 255, 'format' => 'email']);
	}


	/** @param array<string, Shape> $fields */
	public static function object(array $fields): ObjectShape
	{
		return new ObjectShape($fields);
	}


	public static function listOf(Shape $item): ListShape
	{
		return new ListShape($item);
	}


	/**
	 * @internal
	 * @param array<string, mixed> $constraints
	 */
	public static function scalarNette(string $type, array $constraints): Schema
	{
		$schema = match ($type) {
			'int' => Expect::int(),
			'bool' => Expect::bool(),
			default => Expect::string(),
		};
		if (isset($constraints['minimum']) || isset($constraints['maximum'])) {
			$schema->min($constraints['minimum'] ?? null)->max($constraints['maximum'] ?? null);
		}
		if (isset($constraints['maxLength'])) {
			$schema->max($constraints['maxLength']);
		}
		if (isset($constraints['pattern'])) {
			$schema->pattern(trim($constraints['pattern'], '^$'));
		}
		if (isset($constraints['enum'])) {
			$schema = Expect::anyOf(...$constraints['enum']);
		}
		if (($constraints['format'] ?? null) === 'email') {
			$schema->assert(static fn($v): bool => $v === null || $v === '' || filter_var($v, FILTER_VALIDATE_EMAIL) !== false, 'email');
		}
		return $schema;
	}
}
