<?php

/** SPAYD: známé vstupy → přesný řetězec; MSG bez diakritiky a max. 60 znaků; IBAN z čísla účtu. */

declare(strict_types=1);

use App\Application\Company\CompanyMapper;
use App\Application\Pdf\SpaydBuilder;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

Assert::same(
	'SPD*1.0*ACC:CZ1062106701002212345678*AM:12799.90*CC:CZK*DT:20260315*MSG:2611000001*X-VS:2611000001',
	SpaydBuilder::build('CZ1062106701002212345678', null, '12799.90', 'CZK', '2611000001', '2611000001', dueDate: '2026-03-15'),
);
Assert::same(
	'SPD*1.0*ACC:CZ1062106701002212345678+BREXCZPP*AM:1.00*CC:CZK*MSG:FAKTURA ZLUTOUCKY KUN*X-KS:0308*X-SS:42*X-VS:123',
	SpaydBuilder::build('CZ10 6210 6701 0022 1234 5678', 'brexczpp', '1.00', 'CZK', '123', 'Faktura žluťoučký kůň', '0308', '42'),
);
Assert::same(60, strlen(SpaydBuilder::message(str_repeat('Příliš dlouhá zpráva ', 10))));
Assert::same('A B', SpaydBuilder::message('a * b'));

// IBAN se dopočítá z čísla účtu a kódu banky, pokud ho uživatel nezadá
$data = CompanyMapper::bankAccountData(['name' => 'mBank', 'accountNumber' => '670100-2212345678', 'bankCode' => '6210']);
Assert::same('CZ1062106701002212345678', $data->iban);
$data = CompanyMapper::bankAccountData(['name' => 'FIO', 'accountNumber' => '2400000000', 'bankCode' => '2010', 'iban' => 'CZ0000000000000000000000']);
Assert::same('CZ0000000000000000000000', $data->iban);
