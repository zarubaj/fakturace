<?php

declare(strict_types=1);

namespace App\Model\Shared;

use Brick\Money\Money as BrickMoney;
use Doctrine\ORM\Mapping as ORM;


/**
 * Peněžní částka v DB: `<pole>_amount` DECIMAL(15,2) jako řetězec + `<pole>_currency` CHAR(3); bez floatu.
 * Neměnná – změna = nová instance. Výpočty vždy přes Brick\Money (toMoney()).
 */
#[ORM\Embeddable]
final class Money
{
	#[ORM\Column(type: 'decimal', precision: 15, scale: 2)]
	private string $amount;

	#[ORM\Column(type: 'string', length: 3, options: ['fixed' => true])]
	private string $currency;


	private function __construct(string $amount, string $currency)
	{
		$this->amount = $amount;
		$this->currency = $currency;
	}


	public static function of(BrickMoney $money): self
	{
		return new self((string) $money->getAmount()->toScale(2), $money->getCurrency()->getCurrencyCode());
	}


	public static function zero(string $currency): self
	{
		return self::of(BrickMoney::zero($currency));
	}


	public function toMoney(): BrickMoney
	{
		return BrickMoney::of($this->amount, $this->currency);
	}


	/** částka jako řetězec s tečkou a 2 desetinnými místy ("1234.50") */
	public function getAmount(): string
	{
		return (string) $this->toMoney()->getAmount();
	}


	public function getCurrency(): string
	{
		return $this->currency;
	}


	public function equals(self $other): bool
	{
		return $this->toMoney()->isEqualTo($other->toMoney()) && $this->currency === $other->currency;
	}
}
