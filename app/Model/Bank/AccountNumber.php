<?php

declare(strict_types=1);

namespace App\Model\Bank;


/** Tuzemské číslo účtu (předčíslí-číslo/kód banky) bez úvodních nul; porovnání nezávislé na zápisu. */
final readonly class AccountNumber
{
	public function __construct(
		public string $prefix,
		public string $number,
		public ?string $bankCode = null,
	) {
	}


	/** „19-2000145399“ nebo „2000145399“ (případně s „/0800“); null = prázdné nebo samé nuly */
	public static function parse(string $value, ?string $bankCode = null): ?self
	{
		$value = trim($value);
		if (str_contains($value, '/')) {
			[$value, $code] = explode('/', $value, 2);
			$bankCode ??= $code;
		}
		[$prefix, $number] = str_contains($value, '-') ? explode('-', $value, 2) : ['', $value];
		$prefix = ltrim($prefix, '0');
		$number = ltrim($number, '0');
		if ($number === '' || !ctype_digit($number) || ($prefix !== '' && !ctype_digit($prefix))) {
			return null;
		}
		$bankCode = $bankCode === null || trim($bankCode, " 0") === '' ? null : str_pad(trim($bankCode), 4, '0', STR_PAD_LEFT);
		return new self($prefix, $number, $bankCode);
	}


	/** stejný účet (kód banky se porovná, jen když je známý na obou stranách) */
	public function sameAs(self $other): bool
	{
		return $this->prefix === $other->prefix && $this->number === $other->number
			&& ($this->bankCode === null || $other->bankCode === null || $this->bankCode === $other->bankCode);
	}


	/** „19-2000145399“ (bez kódu banky) */
	public function account(): string
	{
		return ($this->prefix !== '' ? $this->prefix . '-' : '') . $this->number;
	}


	public function __toString(): string
	{
		return $this->account() . ($this->bankCode !== null ? '/' . $this->bankCode : '');
	}
}
