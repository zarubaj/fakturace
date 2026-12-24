<?php

declare(strict_types=1);

namespace App\Application\Schema;

use Nette\Schema\Expect;
use Nette\Schema\Schema;


final class ObjectShape extends Shape
{
	/** @param array<string, Shape> $fields */
	public function __construct(
		private readonly array $fields,
	) {
	}


	/** @return array<string, Shape> */
	public function getFields(): array
	{
		return $this->fields;
	}


	public function toNette(): Schema
	{
		$schema = Expect::structure(array_map(static fn(Shape $f): Schema => $f->toNette(), $this->fields))
			->castTo('array');
		if ($this->required) {
			$schema->required();
		}
		return $schema;
	}


	protected function jsonType(): array
	{
		$required = array_keys(array_filter($this->fields, static fn(Shape $f): bool => $f->isRequired()));
		return array_filter([
			'type' => 'object',
			'properties' => array_map(static fn(Shape $f): array => $f->toJsonSchema(), $this->fields),
			'required' => $required,
			'additionalProperties' => false,
		], static fn($v) => $v !== []);
	}
}
