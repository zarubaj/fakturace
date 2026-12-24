<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Company\VatStatus;
use App\Model\Legislation\LegislationSnapshot;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Zákonné limity roku a kolik do nich chybí; hranice z legislativních parametrů daného roku. Fyzická osoba: DPH,
 * paušál, 23 %, pojistné, daňový bonus. Právnická osoba: DPH a obrat mikro / malé účetní jednotky.
 */
final class LimitEvaluator
{
	/**
	 * @param Money $turnover obrat pro DPH (vystavené faktury podle data plnění)
	 * @return list<LimitResult>
	 */
	public function evaluate(TaxYearInput $input, TaxYearResult $result, LegislationSnapshot $p, Money $turnover, VatStatus $vatStatus): array
	{
		$limits = self::vat($p, $turnover, $vatStatus);
		$activity = $input->activity();
		if ($result->social->sideThreshold !== null && !$activity->has(ActivityType::Main, $input->months)) {
			$limits[] = new LimitResult('social_side_threshold', $result->profit, $result->social->sideThreshold, parameter: 'social.side_threshold');
		}
		$flat = $p->get($input->expenseMethod->parameterKey());
		$incomeCap = Money::of($flat->field('cap')->dividedBy($flat->field('rate'), 2, RoundingMode::HalfUp), 'CZK');
		$limits[] = new LimitResult('flat_expense_cap', $result->income, $incomeCap, parameter: $flat->key);
		$limits[] = new LimitResult('tax_high_threshold', $result->incomeTax->taxBase, $p->get('tax_high_threshold')->money(), parameter: 'tax_high_threshold');
		if ($activity->has(ActivityType::Main, $input->months)) {
			$limits[] = new LimitResult('social_max_base', Amounts::times($result->profit, $p->get('social.base_share')->decimal()),
				$p->get('social.max_base')->money(), parameter: 'social.max_base');
		}
		if ($input->childrenCount > 0) {
			$limits[] = new LimitResult('child_bonus_income', $result->incomeTax->bonusIncome, $result->incomeTax->bonusMinIncome, 'min', 'child_bonus_min_income');
		}
		return $limits;
	}


	/**
	 * Limity právnické osoby: DPH (jen neplátce) a kritérium obratu mikro účetní jednotky; malá účetní jednotka
	 * až od 80 % hranice mikro (dřív nemá smysl ji ukazovat).
	 * @param Money $revenue fakturované výnosy roku (vystavené faktury podle data plnění)
	 * @return list<LimitResult>
	 */
	public function evaluateEntity(LegislationSnapshot $p, Money $revenue, VatStatus $vatStatus): array
	{
		$limits = self::vat($p, $revenue, $vatStatus);
		$micro = new LimitResult('accounting_micro', $revenue, $p->get('accounting.micro')->fieldMoney('turnover'), parameter: 'accounting.micro');
		$limits[] = $micro;
		if ($micro->status() !== LimitResult::Ok) {
			$limits[] = new LimitResult('accounting_small', $revenue, $p->get('accounting.small')->fieldMoney('turnover'), parameter: 'accounting.small');
		}
		return $limits;
	}


	/**
	 * Neplátce a identifikovaná osoba: limity registrace (obrat bez daně); plátce: limit obratu pro čtvrtletní
	 * zdaňovací období.
	 * @return list<LimitResult>
	 */
	private static function vat(LegislationSnapshot $p, Money $turnover, VatStatus $vatStatus): array
	{
		if ($vatStatus === VatStatus::Payer) {
			return [new LimitResult('vat_quarterly', $turnover, $p->get('vat.quarterly_turnover_limit')->money(), parameter: 'vat.quarterly_turnover_limit')];
		}
		return [
			new LimitResult('vat_turnover', $turnover, $p->get('vat.turnover_limit')->money(), parameter: 'vat.turnover_limit'),
			new LimitResult('vat_turnover_immediate', $turnover, $p->get('vat.turnover_limit_immediate')->money(), parameter: 'vat.turnover_limit_immediate'),
		];
	}
}
