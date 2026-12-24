<?php

declare(strict_types=1);

namespace App\Infrastructure\Fixture;

use Brick\Money\Money;


/** Faktura historie demo dat – plní se při vystavení, platby z ní berou ID a částku (DemoSeeder). */
final class DemoInvoiceRef
{
	public int $id = 0;

	public Money $total;

	public ?Money $paid = null;
}
