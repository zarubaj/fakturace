<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Model\Account\Account;
use App\Model\Company\Company;
use App\Model\Company\LegalForm;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Shared\Address;


/** Entity pro jednotkové testy bez DB (id nastavené reflexí). */
final class Helpers
{
	public static function setId(object $entity, int $id): object
	{
		$property = new \ReflectionProperty($entity, 'id');
		$property->setValue($entity, $id);
		return $entity;
	}


	public static function company(int $id = 1): Company
	{
		$account = self::setId(new Account('Účet'), 1);
		\assert($account instanceof Account);
		$company = self::setId(new Company($account, 'Jan Test', LegalForm::Individual, '12345678', new Address('Dlouhá 1', 'Praha', '11000')), $id);
		\assert($company instanceof Company);
		return $company;
	}


	public static function series(?Company $company = null, int $id = 1): NumberSeries
	{
		$series = self::setId(NumberSeries::defaultInvoiceSeries($company ?? self::company()), $id);
		\assert($series instanceof NumberSeries);
		return $series;
	}
}
