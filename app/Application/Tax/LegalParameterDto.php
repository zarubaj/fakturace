<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;
use App\Model\Legislation\LegalValue;


/** Legislativní parametr se zdrojem; číselná hodnota ve `value`, strukturovaná (paušál, zaokrouhlení) ve `fields`. */
final readonly class LegalParameterDto extends Dto
{
	/**
	 * @param array<string, string> $fields
	 * @param list<string> $legalForms
	 */
	public function __construct(
		public string $key,
		public string $id,
		public ?string $value,
		public array $fields,
		/** právní formy, pro které parametr platí (individual, legal_entity) */
		#[ListOf('string')]
		public array $legalForms,
		public string $validFrom,
		public ?string $validTo,
		public string $legalRef,
		public ?string $sourceUrl,
		public ?string $note,
		public ?string $formula,
	) {
	}


	public static function from(LegalValue $v): self
	{
		return self::fromArray($v->toArray());
	}


	/** @param array<string, mixed> $a LegalValue::toArray() (i ze snapshotu) */
	public static function fromArray(array $a): self
	{
		$value = $a['value'] ?? null;
		/** @var array<string, string> $fields */
		$fields = is_array($value) ? $value : [];
		$str = static fn(mixed $v): ?string => $v === null ? null : (string) $v;
		/** @var list<string> $forms */
		$forms = is_array($a['legalForms'] ?? null) ? array_values($a['legalForms']) : ['individual']; // snapshoty před zavedením právní formy
		return new self(
			(string) $a['key'], (string) $a['id'], is_array($value) ? null : $str($value), $fields, $forms,
			(string) $a['validFrom'], $str($a['validTo'] ?? null), (string) $a['legalRef'],
			$str($a['sourceUrl'] ?? null), $str($a['note'] ?? null), $str($a['formula'] ?? null),
		);
	}
}
