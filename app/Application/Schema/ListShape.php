<?php

declare(strict_types=1);

namespace App\Application\Schema;

use Nette\Schema\Expect;
use Nette\Schema\Schema;


final class ListShape extends Shape
{
	private ?int $minItems = null;
	private ?int $maxItems = null;


	public function __construct(
		private readonly Shape $item,
	) {
		$this->default = [];
	}


	public function min(int $min): self
	{
		$this->minItems = $min;
		return $this;
	}


	public function max(int $max): self
	{
		$this->maxItems = $max;
		return $this;
	}


	public function toNette(): Schema
	{
		$schema = Expect::listOf($this->item->toNette())->min($this->minItems)->max($this->maxItems);
		if ($this->required) {
			$schema->required();
		} elseif ($this->nullable) {
			// nepovinný nullable seznam: vynechaný = null (např. „beze změny“), ne prázdný seznam
			$schema->nullable()->default(null);
		}
		return $schema;
	}


	protected function jsonType(): array
	{
		return array_filter([
			'type' => 'array',
			'items' => $this->item->toJsonSchema(),
			'minItems' => $this->minItems,
			'maxItems' => $this->maxItems,
		], static fn($v) => $v !== null);
	}
}
