<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Money\Money;


/**
 * Příjmy a obrat firmy z faktur a plateb (vždy se dopočítávají, neukládají):
 * příjmy = přijaté platby (peněžní princip daňové evidence), obrat pro DPH = vystavené faktury podle data plnění.
 */
interface IncomeSource
{
	/** @return array<int, Money> měsíc (1–12) → součet plateb v CZK přijatých v [from, to] k vystaveným fakturám */
	public function paymentsByMonth(int $companyId, \DateTimeImmutable $from, \DateTimeImmutable $to): array;


	/**
	 * Fakturované výnosy = obrat pro DPH po měsících (u právnické osoby hlavní veličina přehledu).
	 * @return array<int, Money> měsíc (1–12) → vystavené nestornované faktury v CZK s datem plnění (jinak vystavení) v [from, to]
	 */
	public function revenueByMonth(int $companyId, \DateTimeImmutable $from, \DateTimeImmutable $to): array;


	/** @return list<int> roky s vystavenou fakturou nebo přijatou platbou */
	public function activeYears(int $companyId): array;
}
