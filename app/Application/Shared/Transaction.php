<?php

declare(strict_types=1);

namespace App\Application\Shared;


/** Transakční hranice aplikační služby: vše uvnitř se uloží (flush) a commitne, nebo nic. */
interface Transaction
{
	/**
	 * @template T
	 * @param callable(): T $callback
	 * @return T
	 */
	public function run(callable $callback): mixed;


	/** uložení rozpracovaných změn uvnitř run() (např. kvůli vygenerovaným id) */
	public function flush(): void;
}
