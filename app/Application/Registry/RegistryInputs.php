<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


final class RegistryInputs
{
	public static function lookup(): ObjectShape
	{
		return S::object([
			'ico' => S::pattern('^\d{8}$', 8)->required()->description('IČO (8 číslic)'),
		]);
	}


	/** kontrolní číslice IČO (vážený součet modulo 11) */
	public static function isValidIco(string $ico): bool
	{
		if (!preg_match('~^\d{8}$~D', $ico)) {
			return false;
		}
		$sum = 0;
		for ($i = 0; $i < 7; $i++) {
			$sum += (int) $ico[$i] * (8 - $i);
		}
		return (int) $ico[7] === (11 - $sum % 11) % 10;
	}
}
