<?php

/** MoneyFormatter: nezlomitelná mezera po tisících, desetinná čárka, „Kč“, jiné měny ISO kód; množství bez nul. */

declare(strict_types=1);

use App\Presentation\Format\MoneyFormatter;
use Nette\Localization\Translator;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$translator = new class implements Translator {
	public function translate(\Stringable|string $message, mixed ...$parameters): string
	{
		return $message === 'ui.money.CZK' ? $parameters[0]['amount'] . ' Kč' : (string) $message;
	}
};
$f = new MoneyFormatter($translator);
$nb = "\u{00A0}";
Assert::same("1{$nb}234,50 Kč", $f->format('1234.5', 'CZK'));
Assert::same("12{$nb}799,90 Kč", $f->format('12799.90', 'CZK'));
Assert::same('0,00 Kč', $f->format('0', 'CZK'));
Assert::same("1{$nb}000{$nb}000,00 Kč", $f->format('1000000', 'CZK'));
Assert::same('−0,40 Kč', $f->format('-0.40', 'CZK'));
Assert::same("1{$nb}234,50{$nb}EUR", $f->format('1234.50', 'EUR'));
Assert::same('10,5', MoneyFormatter::quantity('10.500'));
Assert::same('1', MoneyFormatter::quantity('1.000'));
Assert::same('0,125', MoneyFormatter::quantity('0.125'));
