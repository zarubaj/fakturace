<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use App\Model\Company\LegalForm;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Jeden záznam legislativního parametru s platností (config/legislation/cz/*.neon). Hodnota je číslo jako řetězec
 * („0.35“, „17139“) nebo struktura (paušál {rate, cap}, zaokrouhlení {mode, step}). U odvozené hodnoty je
 * `formula` + `round` a výpočet používá publikovanou hodnotu (`published` je pak v $value). Každý záznam platí jen
 * pro vyjmenované právní formy (`legal_forms`) – pro ostatní se chová, jako by neexistoval.
 */
final readonly class LegalValue
{
	/**
	 * @param string|array<string, string> $value
	 * @param list<LegalForm> $legalForms
	 */
	public function __construct(
		public string $key,
		public string|array $value,
		public array $legalForms,
		public \DateTimeImmutable $validFrom,
		public ?\DateTimeImmutable $validTo,
		public string $legalRef,
		public ?string $sourceUrl = null,
		public ?string $note = null,
		public ?string $id = null,
		public ?string $formula = null,
		public ?string $round = null,
		public bool $superseded = false,
		public ?string $supersedes = null,
	) {
	}


	public function isValidAt(\DateTimeImmutable $at): bool
	{
		$day = $at->format('Y-m-d');
		return !$this->superseded
			&& $this->validFrom->format('Y-m-d') <= $day
			&& ($this->validTo === null || $day <= $this->validTo->format('Y-m-d'));
	}


	public function appliesTo(LegalForm $form): bool
	{
		return in_array($form, $this->legalForms, true);
	}


	public function decimal(): BigDecimal
	{
		if (is_array($this->value)) {
			throw new \LogicException("Parametr {$this->key} je struktura, ne číslo.");
		}
		return BigDecimal::of($this->value);
	}


	/** částka v Kč */
	public function money(): Money
	{
		return Money::of($this->decimal()->toScale(2, RoundingMode::HalfUp), 'CZK');
	}


	public function field(string $name): BigDecimal
	{
		if (!is_array($this->value) || !isset($this->value[$name])) {
			throw new \LogicException("Parametr {$this->key} nemá položku $name.");
		}
		return BigDecimal::of($this->value[$name]);
	}


	public function fieldMoney(string $name): Money
	{
		return Money::of($this->field($name)->toScale(2, RoundingMode::HalfUp), 'CZK');
	}


	public function text(string $name): string
	{
		if (!is_array($this->value) || !isset($this->value[$name])) {
			throw new \LogicException("Parametr {$this->key} nemá položku $name.");
		}
		return $this->value[$name];
	}


	/** jednoznačná identita záznamu pro otisk pravidel (rules_fingerprint) */
	public function identity(): string
	{
		return $this->id ?? $this->key . '@' . $this->validFrom->format('Y-m-d');
	}


	/** @return array{key: string, id: string, value: string|array<string, string>, legalForms: list<string>, validFrom: string, validTo: string|null, legalRef: string, sourceUrl: string|null, note: string|null, formula: string|null} */
	public function toArray(): array
	{
		return [
			'key' => $this->key,
			'id' => $this->identity(),
			'value' => $this->value,
			'legalForms' => array_map(static fn(LegalForm $f): string => $f->value, $this->legalForms),
			'validFrom' => $this->validFrom->format('Y-m-d'),
			'validTo' => $this->validTo?->format('Y-m-d'),
			'legalRef' => $this->legalRef,
			'sourceUrl' => $this->sourceUrl,
			'note' => $this->note,
			'formula' => $this->formula,
		];
	}
}
