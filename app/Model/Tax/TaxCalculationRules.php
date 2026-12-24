<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Company\LegalForm;
use App\Model\Legislation\MissingLegislation;
use App\Model\Tax\Rules\HealthInsuranceRules;
use App\Model\Tax\Rules\HealthInsuranceRules2024Plus;
use App\Model\Tax\Rules\IncomeTaxRules;
use App\Model\Tax\Rules\IncomeTaxRules2024Plus;
use App\Model\Tax\Rules\Rules;
use App\Model\Tax\Rules\SocialInsuranceRules;
use App\Model\Tax\Rules\SocialInsuranceRules2024Plus;


/**
 * Výběr výpočetních strategií podle právní formy a roku: platí ta dané formy s nejvyšším validFromYear ≤ rok. Nová
 * legislativa (jiná logika, ne jen hodnota) = nová třída s vlastním validFromYear přidaná sem; starší zůstávají pro
 * zpětné roky. Právnická osoba zatím žádnou strategii nemá (Daňový přehled PO nic nepočítá).
 */
final class TaxCalculationRules
{
	/**
	 * @param list<IncomeTaxRules> $incomeTax
	 * @param list<SocialInsuranceRules> $social
	 * @param list<HealthInsuranceRules> $health
	 */
	public function __construct(
		private readonly array $incomeTax = [new IncomeTaxRules2024Plus],
		private readonly array $social = [new SocialInsuranceRules2024Plus],
		private readonly array $health = [new HealthInsuranceRules2024Plus],
	) {
	}


	public function incomeTax(int $year, LegalForm $form): IncomeTaxRules
	{
		$rules = self::select($this->incomeTax, $year, $form, 'rules.income_tax');
		\assert($rules instanceof IncomeTaxRules);
		return $rules;
	}


	public function social(int $year, LegalForm $form): SocialInsuranceRules
	{
		$rules = self::select($this->social, $year, $form, 'rules.social');
		\assert($rules instanceof SocialInsuranceRules);
		return $rules;
	}


	public function health(int $year, LegalForm $form): HealthInsuranceRules
	{
		$rules = self::select($this->health, $year, $form, 'rules.health');
		\assert($rules instanceof HealthInsuranceRules);
		return $rules;
	}


	/** @return list<string> krátké názvy strategií platných pro formu a rok (přehled „Parametry roku“) */
	public function names(int $year, LegalForm $form): array
	{
		$names = [];
		foreach ([$this->incomeTax, $this->social, $this->health] as $candidates) {
			try {
				$rules = self::select($candidates, $year, $form, '');
				$names[] = substr((string) strrchr('\\' . $rules::class, '\\'), 1);
			} catch (MissingLegislation) {
				// oblast pro formu nebo rok nemá strategii
			}
		}
		return $names;
	}


	/**
	 * @param list<Rules> $candidates
	 * @throws MissingLegislation
	 */
	private static function select(array $candidates, int $year, LegalForm $form, string $key): Rules
	{
		$best = null;
		foreach ($candidates as $rules) {
			if ($rules::legalForm() === $form && $rules::validFromYear() <= $year && ($best === null || $rules::validFromYear() > $best::validFromYear())) {
				$best = $rules;
			}
		}
		return $best ?? throw new MissingLegislation($key, new \DateTimeImmutable(sprintf('%04d-01-01', $year)));
	}
}
