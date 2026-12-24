<?php

declare(strict_types=1);

namespace App\Application\Schema;

use Nette\Schema\Elements\AnyOf;
use Nette\Schema\Elements\Type;
use Nette\Schema\Schema;


final class ScalarShape extends Shape
{
	/** @param array<string, mixed> $constraints JSON Schema omezení (maxLength, pattern, minimum, maximum, enum, format) */
	public function __construct(
		private readonly string $type,
		private readonly array $constraints,
	) {
	}


	/** string | int | bool | … (S::scalarNette) */
	public function getType(): string
	{
		return $this->type;
	}


	public function toNette(): Schema
	{
		$schema = S::scalarNette($this->type, $this->constraints);
		\assert($schema instanceof Type || $schema instanceof AnyOf);
		// nepovinné pole smí být null (chybějící hodnota); povinné jen při výslovném nullable()
		if ($this->nullable || !$this->required) {
			$schema->nullable();
		}
		if ($this->required) {
			$schema->required();
		} elseif ($this->default !== null) {
			$schema->default($this->default);
		}
		return $schema;
	}


	protected function jsonType(): array
	{
		return ['type' => match ($this->type) {
			'int' => 'integer',
			'bool' => 'boolean',
			default => 'string',
		}] + $this->constraints;
	}
}
