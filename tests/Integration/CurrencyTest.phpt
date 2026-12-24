<?php

/** Cizí měny: kurz ČNB k datu vystavení / ruční, účet v měně faktury, SPAYD, platby s částkou v Kč, změna měny. */

declare(strict_types=1);

use App\Application\Company\SaveBankAccountHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Pdf\SpaydBuilder;
use App\Infrastructure\ExchangeRate\CnbExchangeRates;
use App\Model\Shared\DomainError;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');
$ctx = $s->newTenant();
$eurAccount = $s->get(SaveBankAccountHandler::class)->handle($ctx, null, [
	'name' => 'Wise EUR', 'accountNumber' => '2400123456', 'bankCode' => '2010', 'currency' => 'EUR',
])->id;

// faktura v EUR: kurz ČNB (fixtura 25) k datu vystavení, odhad v Kč, výchozí účet v měně faktury
$items = [['name' => 'Consulting', 'quantity' => '10', 'unitPrice' => '80.00']];
$eur = $s->issued($ctx, ['currency' => 'EUR', 'items' => $items]);
Assert::same('EUR', $eur->currency);
Assert::same('800.00', $eur->total);
Assert::same('25.000000', $eur->exchangeRate);
Assert::same('20000.00', $eur->nativeTotal);
Assert::same($eurAccount, $eur->bankAccountId);
Assert::contains('*CC:EUR*', (string) SpaydBuilder::forInvoice($eur));
Assert::contains('*AM:800.00*', (string) SpaydBuilder::forInvoice($eur));

// ruční kurz
Assert::same('24.500000', $s->draft($ctx, ['currency' => 'EUR', 'exchangeRate' => '24.5', 'items' => $items])->exchangeRate);
// měna bez kurzu (fixtura nezná) → doménová chyba, s ručním kurzem projde
Assert::exception(fn() => $s->draft($ctx, ['currency' => 'GBP', 'items' => $items]), DomainError::class, 'exchange_rate.unavailable');
Assert::same('29.100000', $s->draft($ctx, ['currency' => 'GBP', 'exchangeRate' => '29.1', 'items' => $items])->exchangeRate);
// CZK má kurz 1 i při zadaném kurzu
Assert::same('1.000000', $s->draft($ctx, ['exchangeRate' => '24.5'])->exchangeRate);

// platba na CZK účet: částka v EUR + skutečně připsané Kč (kurz z toho odvozený)
$paid = $s->get(RecordPaymentHandler::class)->handle($ctx, $eur->id, ['amount' => '500.00', 'nativeAmount' => '12350.00', 'paidOn' => '2026-03-10']);
Assert::same('partially_paid', $paid->paymentStatus);
Assert::same('12350.00', $paid->payments[0]->nativeAmount);
Assert::same('EUR', $paid->payments[0]->currency);
// bez Kč → přepočet kurzem ČNB ke dni úhrady
$paid = $s->get(RecordPaymentHandler::class)->handle($ctx, $eur->id, ['amount' => '300.00']);
Assert::same('paid', $paid->paymentStatus);
Assert::same('7500.00', $paid->payments[1]->nativeAmount);
$db = $s->get(Doctrine\DBAL\Connection::class);
Assert::same('24.700000', $db->fetchOne('SELECT exchange_rate FROM payment WHERE id = ?', [$paid->payments[0]->id]));

// měnu dokladu s platbami nejde změnit
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $eur->id, ['currency' => 'CZK', 'customer' => ['name' => 'X'], 'items' => $items]), DomainError::class);

// koncept: změna měny přepočítá částky v nové měně
$draft = $s->draft($ctx, ['currency' => 'EUR', 'items' => $items]);
$czk = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $draft->id, ['customer' => ['name' => 'X'], 'items' => [['name' => 'A', 'unitPrice' => '1000']]]);
Assert::same('CZK', $czk->currency);
Assert::same('1000.00', $czk->nativeTotal);

// parser lístku ČNB: kurz za 1 jednotku (množství 100)
$rates = CnbExchangeRates::parse("06.11.2026 #214\nzemě|měna|množství|kód|kurz\nEMU|euro|1|EUR|24,345\nFilipíny|peso|100|PHP|34,602\n");
Assert::same(['EUR' => '24.345000', 'PHP' => '0.346020'], $rates);
