<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Company\VatStatus;


/**
 * Režim DPH dokladu. Vydaný doklad ho dostane podle stavu firmy k DUZP; přijatý
 * doklad je vždy with_vat (sazby z dokladu dodavatele, reverse_charge = samovyměření ve sloupci reverse_charge).
 */
enum VatMode: string
{
	/** neplátce, identifikovaná osoba v tuzemsku – bez DPH */
	case None = 'none';
	/** plátce, tuzemské zdanitelné plnění – sazby položek */
	case WithVat = 'with_vat';
	/** tuzemské přenesení daňové povinnosti (§ 92a) – daň odvede zákazník */
	case ReverseCharge = 'reverse_charge';
	/** služba / zboží osobě registrované v jiném členském státě (§ 9 odst. 1, § 64) – daň odvede zákazník */
	case EuReverseCharge = 'eu_reverse_charge';
	/** místo plnění mimo tuzemsko (třetí země) */
	case OutsideScope = 'outside_scope';
	/** osvobozené plnění – povinný důvod */
	case Exempt = 'exempt';

	/** členské státy EU kromě ČR (kódy zemí; Řecko i jako EL – prefix DIČ) */
	public const array EuCountries = [
		'AT', 'BE', 'BG', 'CY', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV',
		'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
	];


	/** @return list<self> režimy dovolené pro stav firmy */
	public static function allowedFor(VatStatus $status): array
	{
		return match ($status) {
			VatStatus::None => [self::None],
			VatStatus::Identified => [self::None, self::EuReverseCharge, self::OutsideScope],
			VatStatus::Payer => [self::WithVat, self::ReverseCharge, self::EuReverseCharge, self::OutsideScope, self::Exempt],
		};
	}


	/** výchozí režim podle stavu a odběratele (jen předvyplnění) */
	public static function defaultFor(VatStatus $status, string $customerCountry, ?string $customerDic): self
	{
		if ($status === VatStatus::None) {
			return self::None;
		}
		$country = strtoupper($customerCountry);
		if ($country !== '' && $country !== 'CZ') {
			if (in_array($country, self::EuCountries, true)) {
				return $customerDic !== null && $customerDic !== '' ? self::EuReverseCharge : ($status === VatStatus::Payer ? self::WithVat : self::None);
			}
			return self::OutsideScope;
		}
		return $status === VatStatus::Payer ? self::WithVat : self::None;
	}


	/**
	 * Neplátce fakturuje odběrateli z jiného členského státu s DIČ (služba osobě povinné k dani): vzniká mu povinnost
	 * registrace identifikované osoby do 15 dnů (§ 6i) – jen upozornění.
	 */
	public static function requiresIdentification(VatStatus $status, string $customerCountry, ?string $customerDic): bool
	{
		return $status === VatStatus::None
			&& in_array(strtoupper($customerCountry), self::EuCountries, true)
			&& $customerDic !== null && trim($customerDic) !== '';
	}


	/** daňový doklad s DPH na položkách */
	public function hasRates(): bool
	{
		return $this === self::WithVat;
	}


	/** režim vyžaduje DIČ dodavatele na dokladu (§ 29) */
	public function requiresSupplierDic(): bool
	{
		return $this !== self::None && $this !== self::OutsideScope;
	}


	/** daň odvede zákazník – DIČ odběratele povinné */
	public function isReverseCharge(): bool
	{
		return $this === self::ReverseCharge || $this === self::EuReverseCharge;
	}
}
