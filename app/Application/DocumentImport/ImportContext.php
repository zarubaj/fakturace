<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\PaymentMethod;
use App\Model\NumberSeries\NumberSeries;


/** @internal číselníky firmy načtené jednou pro celou dávku importu */
final readonly class ImportContext
{
	/**
	 * @param list<NumberSeries> $series aktivní řady faktur
	 * @param list<PaymentMethod> $paymentMethods
	 * @param list<BankAccount> $bankAccounts
	 */
	public function __construct(
		public Company $company,
		public array $series,
		public array $paymentMethods,
		public array $bankAccounts,
		public bool $createContacts,
		/** řada přijatých dokladů (import přijatých faktur) */
		public ?NumberSeries $receivedSeries = null,
	) {
	}
}
