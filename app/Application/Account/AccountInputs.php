<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Company\CompanyInputs;
use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


final class AccountInputs
{
	public const int MinPasswordLength = 10;


	/** registrace: uživatel + první firma v jednom kroku */
	public static function registration(): ObjectShape
	{
		return S::object([
			'name' => S::string()->required(),
			'email' => S::email()->required(),
			'password' => S::string(200)->required(),
			'company' => CompanyInputs::company()->required(),
		]);
	}
}
