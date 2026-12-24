<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Company\BankAccount;
use App\Model\Company\PaymentMethod;
use App\Model\Contact\Contact;
use App\Model\Finance\FinanceCategory;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Shared\PartySnapshot;
use Brick\Math\BigDecimal;


/** Obsah konceptu dokladu (CreateInvoiceDraft / UpdateInvoiceDraft). */
final readonly class DraftData
{
	/**
	 * @param PartySnapshot $customer inline odběratel; při vyplněném $contact se bere z kontaktu
	 * @param list<ItemData> $items
	 */
	public function __construct(
		public ?Contact $contact,
		public PartySnapshot $customer,
		public \DateTimeImmutable $issueDate,
		public \DateTimeImmutable $dueDate,
		public ?PaymentMethod $paymentMethod,
		public ?BankAccount $bankAccount,
		public ?NumberSeries $numberSeries,
		public ?string $variableSymbol,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		public string $noteBefore,
		public string $noteFooter,
		public array $items,
		/** kategorie hlavičky – výchozí pro položky bez vlastní kategorie */
		public ?FinanceCategory $category = null,
		/** měna dokladu; null = výchozí měna firmy */
		public ?string $currency = null,
		/** CZK za 1 jednotku měny (kurz ČNB k DUZP nebo ručně); u CZK 1 */
		public ?BigDecimal $exchangeRate = null,
		/** období plnění / předplatného od–do (obě, nebo žádné) */
		public ?\DateTimeImmutable $periodFrom = null,
		public ?\DateTimeImmutable $periodTo = null,
		/** DUZP; null = výchozí, výzva k úhradě DUZP nemá */
		public ?\DateTimeImmutable $taxableSupplyDate = null,
		/** režim DPH; null = výchozí podle stavu firmy k DUZP a odběratele */
		public ?VatMode $vatMode = null,
		/** důvod osvobození (režim exempt) */
		public ?string $exemptionReason = null,
		/** důvod opravy (jen opravný daňový doklad) */
		public ?string $correctionReason = null,
	) {
	}
}
