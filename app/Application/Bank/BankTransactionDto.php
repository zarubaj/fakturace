<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Payment\BankTransaction;


final readonly class BankTransactionDto extends Dto
{
	public function __construct(
		public int $id,
		public int $bankAccountId,
		public string $bankAccountName,
		public string $bookedOn,
		/** se znaménkem: příchozí kladná, odchozí záporná */
		public string $amount,
		public string $currency,
		public ?string $counterpartyAccount,
		public ?string $counterpartyBankCode,
		public ?string $counterpartyName,
		public ?string $variableSymbol,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		public ?string $message,
		public string $externalId,
		public string $source,
		/** unmatched | partial | matched | ignored | outgoing */
		public string $matchStatus,
		public string $assignedAmount,
		public string $unassignedAmount,
		public ?int $importId,
		/** zařazení bez dokladu */
		public ?int $categoryId = null,
		public ?string $categoryName = null,
		public ?string $note = null,
		/** pravidlo, které pohyb zařadilo */
		public ?int $paymentRuleId = null,
		public ?string $paymentRuleName = null,
		/** protipohyb převodu mezi vlastními účty */
		public ?int $counterpartTransactionId = null,
	) {
	}


	public static function from(BankTransaction $t): self
	{
		return new self(
			$t->getId(), $t->getBankAccount()->getId(), $t->getBankAccount()->getName(), (string) Formats::date($t->getBookedOn()),
			Formats::amount($t->getAmount()), $t->getAmount()->getCurrency()->getCurrencyCode(),
			$t->getCounterpartyAccount(), $t->getCounterpartyBankCode(), $t->getCounterpartyName(),
			$t->getVariableSymbol(), $t->getConstantSymbol(), $t->getSpecificSymbol(), $t->getMessage(),
			$t->getExternalId(), $t->getSource()->value, $t->getMatchStatus()->value,
			Formats::amount($t->assignedAmount()), Formats::amount($t->unassignedAmount()), $t->getImportBatch()?->getId(),
			$t->getCategory()?->getId(), $t->getCategory()?->getPath(), $t->getNote(),
			$t->getPaymentRule()?->getId(), $t->getPaymentRule()?->getName(), $t->getCounterpartTransaction()?->getId(),
		);
	}


	public function counterparty(): ?string
	{
		return $this->counterpartyAccount === null ? null
			: $this->counterpartyAccount . ($this->counterpartyBankCode !== null ? '/' . $this->counterpartyBankCode : '');
	}


	public function isIncoming(): bool
	{
		return !str_starts_with($this->amount, '-');
	}
}
