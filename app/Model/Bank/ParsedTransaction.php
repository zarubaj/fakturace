<?php

declare(strict_types=1);

namespace App\Model\Bank;

use Brick\Math\BigDecimal;


/** Jeden pohyb z výpisu; částka se znaménkem (příchozí kladná, odchozí záporná) v jednotkách měny účtu. */
final readonly class ParsedTransaction
{
	/** @param array<string, string> $raw původní pole záznamu (do bank_transaction.raw_data) */
	public function __construct(
		public string $externalId,
		public \DateTimeImmutable $bookedOn,
		public BigDecimal $amount,
		public ?AccountNumber $counterparty = null,
		public ?string $counterpartyName = null,
		public ?string $variableSymbol = null,
		public ?string $constantSymbol = null,
		public ?string $specificSymbol = null,
		public ?string $message = null,
		public ?string $currency = null,
		public array $raw = [],
	) {
	}


	public function withMessage(string $message): self
	{
		return new self(
			$this->externalId, $this->bookedOn, $this->amount, $this->counterparty, $this->counterpartyName,
			$this->variableSymbol, $this->constantSymbol, $this->specificSymbol, $message, $this->currency, $this->raw,
		);
	}
}
