<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Company\PaymentMethod;
use App\Model\Contact\Contact;
use App\Model\Finance\FinanceCategory;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Shared\BankSnapshot;
use App\Model\Shared\PartySnapshot;
use Brick\Math\BigDecimal;
use Brick\Money\Money;


/** Obsah přijatého dokladu (faktura nebo účtenka od dodavatele) – založení i úprava (i zaevidovaného). */
final readonly class ReceivedData
{
	/**
	 * @param PartySnapshot $supplier inline dodavatel; při vyplněném $contact se bere z kontaktu
	 * @param BankSnapshot $supplierBank účet dodavatele pro úhradu (QR / příkaz)
	 * @param list<ItemData> $items položky se sazbou DPH
	 */
	public function __construct(
		public ?Contact $contact,
		public PartySnapshot $supplier,
		public ?string $supplierNumber,
		public \DateTimeImmutable $issueDate,
		public \DateTimeImmutable $taxableSupplyDate,
		public \DateTimeImmutable $receivedAt,
		public \DateTimeImmutable $dueDate,
		public ?PaymentMethod $paymentMethod,
		public BankSnapshot $supplierBank,
		public ?NumberSeries $numberSeries,
		public ?string $variableSymbol,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		public array $items,
		public bool $pricesIncludeVat = false,
		public ?FinanceCategory $category = null,
		/** přepis daňové uznatelnosti kategorie (null = podle kategorie) */
		public ?bool $taxDeductible = null,
		public bool $vatDeductible = true,
		public int $vatDeductionRatio = 100,
		public bool $reverseCharge = false,
		/** celkem k úhradě podle dokladu dodavatele – kontrola proti výpočtu (tolerance 1 Kč) */
		public ?Money $declaredTotal = null,
		public ?string $currency = null,
		public ?BigDecimal $exchangeRate = null,
		public string $note = '',
	) {
	}
}
