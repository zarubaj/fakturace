<?php

declare(strict_types=1);

namespace App\Application\Schema;

use Nette\Schema\Schema;


/**
 * Jedna definice vstupu služby → validace a normalizace (nette/schema) i JSON Schema (MCP tools, OpenAPI).
 * Vstupy jsou vždy pole z adaptéru (formulář, JSON, argumenty MCP), čísla a částky jako řetězce.
 */
abstract class Shape
{
	protected bool $required = false;
	protected bool $nullable = false;
	protected mixed $default = null;
	protected ?string $description = null;


	public function required(bool $required = true): static
	{
		$this->required = $required;
		return $this;
	}


	public function nullable(bool $nullable = true): static
	{
		$this->nullable = $nullable;
		return $this;
	}


	public function default(mixed $default): static
	{
		$this->default = $default;
		return $this;
	}


	public function description(string $description): static
	{
		$this->description = $description;
		return $this;
	}


	public function isRequired(): bool
	{
		return $this->required;
	}


	abstract public function toNette(): Schema;


	/** @return array<string, mixed> */
	abstract protected function jsonType(): array;


	/** @return array<string, mixed> */
	public function toJsonSchema(): array
	{
		$schema = $this->jsonType();
		if ($this->nullable && isset($schema['type']) && is_string($schema['type'])) {
			$schema['type'] = [$schema['type'], 'null'];
		}
		if ($this->description !== null) {
			$schema['description'] = $this->description;
		}
		if ($this->default !== null) {
			$schema['default'] = $this->default;
		}
		return $schema;
	}
}
