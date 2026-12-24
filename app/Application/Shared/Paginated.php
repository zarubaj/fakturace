<?php

declare(strict_types=1);

namespace App\Application\Shared;


/**
 * @template T
 */
final readonly class Paginated
{
	/** @param list<T> $items */
	public function __construct(
		public array $items,
		public int $total,
		public int $page,
		public int $limit,
	) {
	}


	public function pageCount(): int
	{
		return max(1, (int) ceil($this->total / max(1, $this->limit)));
	}


	/**
	 * @param callable(T): array<string, mixed> $map
	 * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
	 */
	public function toArray(callable $map): array
	{
		return ['items' => array_map($map, $this->items), 'total' => $this->total, 'page' => $this->page, 'limit' => $this->limit];
	}
}
