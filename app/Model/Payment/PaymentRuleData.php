<?php

declare(strict_types=1);

namespace App\Model\Payment;

use App\Model\Company\BankAccount;
use App\Model\Finance\FinanceCategory;
use Brick\Math\BigDecimal;


final readonly class PaymentRuleData
{
	public function __construct(
		public string $name,
		public FinanceCategory $category,
		public PaymentRuleDirection $direction = PaymentRuleDirection::Any,
		public ?BankAccount $bankAccount = null,
		/** číslo protiúčtu; „*“ zastoupí libovolné znaky (např. „721-*“ = předčíslí 721) */
		public ?string $counterpartyAccount = null,
		public ?string $counterpartyBankCode = null,
		public ?string $variableSymbol = null,
		public ?string $specificSymbol = null,
		public ?string $constantSymbol = null,
		/** text zprávy nebo názvu protistrany obsahuje (bez ohledu na velikost písmen a diakritiku) */
		public ?string $messageContains = null,
		/** absolutní částka od–do (včetně) */
		public ?BigDecimal $amountFrom = null,
		public ?BigDecimal $amountTo = null,
		public string $note = '',
		public int $priority = 0,
		public bool $active = true,
	) {
	}
}
