<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


final class ContactInputs
{
	public static function contact(): ObjectShape
	{
		return S::object([
			'name' => S::string()->required()->description('Název nebo jméno odběratele'),
			'ico' => S::pattern('^\d{8}$', 8)->nullable(),
			'dic' => S::pattern('^[A-Z]{2}[0-9A-Z]{2,12}$', 14)->nullable()->description('DIČ; české DIČ se při uložení ověří v Registru plátců DPH (plátce, nespolehlivý plátce)'),
			'vatPayer' => S::bool()->nullable()->description('Plátce DPH (předvyplní ARES / registr); prázdné = neměnit'),
			'street' => S::string()->nullable(),
			'city' => S::string()->nullable(),
			'zip' => S::string(20)->nullable(),
			'country' => S::pattern('^[A-Z]{2}$', 2)->default('CZ'),
			'email' => S::email()->nullable(),
			'billingEmails' => S::listOf(S::email())->max(10)->description('Fakturační e-maily (příjemci dokladů); prázdné = e-mail kontaktu'),
			'phone' => S::string(50)->nullable(),
			'defaultDueDays' => S::int(0, 365)->nullable()->description('Splatnost pro tohoto odběratele (jinak výchozí firmy)'),
			'note' => S::text()->nullable(),
			'bankAccounts' => S::listOf(S::object([
				'accountNumber' => S::pattern('^(\d{1,6}-)?\d{1,10}$', 20)->nullable()->description('Tuzemský účet vč. předčíslí'),
				'bankCode' => S::pattern('^\d{4}$', 4)->nullable(),
				'iban' => S::pattern('^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$', 34)->nullable()->description('Zahraniční účet, nebo prázdné = dopočítá se z tuzemského'),
				'bic' => S::pattern('^[A-Z0-9]{8}([A-Z0-9]{3})?$', 11)->nullable(),
				'isDefault' => S::bool()->default(false)->description('Výchozí účet pro příkaz k úhradě a QR platbu'),
				'note' => S::string()->nullable(),
			]))->max(20)->nullable()->default(null)->description('Bankovní účty kontaktu (párování plateb podle protiúčtu, úhrada přijatých dokladů); vynechané = beze změny'),
		]);
	}


	public static function filter(): ObjectShape
	{
		return S::object([
			'query' => S::string()->nullable(),
			'active' => S::bool()->nullable(),
			'page' => S::int(1)->default(1),
			'limit' => S::int(1, 100)->default(25),
		]);
	}
}
