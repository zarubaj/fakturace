<?php

/**
 * Přijaté doklady a kontakty s DPH: odpočet jen v plátcovství (k DUZP), samovyměření
 * (daň k přiznání, k úhradě základ), identifikovaná osoba bez odpočtu, kontakt plátce / nespolehlivý plátce
 * z Registru plátců DPH (při uložení i ručně), varování o ručení (nespolehlivý, nezveřejněný účet), nedostupný
 * registr nic neblokuje, REST.
 */

declare(strict_types=1);

use App\Application\Contact\CheckContactVatHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Expense\CheckReceivedSupplierQuery;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Shared\AuditLog;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\FixtureVatPayerRegistry;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 10:00:00');
$ctx = $s->newTenant('Rita Přijímací');
$contacts = $s->get(SaveContactHandler::class);
$save = $s->get(SaveReceivedDocumentHandler::class);
$check = $s->get(CheckReceivedSupplierQuery::class);

// kontakt s českým DIČ se při uložení ověří v registru
$reliable = $contacts->handle($ctx, null, ['name' => 'Ukázka Rejstříku s.r.o.', 'ico' => '12345679', 'dic' => 'CZ12345679']);
Assert::same([true, false], [$reliable->vatPayer, $reliable->vatUnreliable]);
Assert::same('2026-03-10T10:00:00+01:00', $reliable->vatCheckedAt);
$unreliable = $contacts->handle($ctx, null, ['name' => 'Nespolehlivý dodavatel s.r.o.', 'dic' => 'CZ99999990', 'bankAccounts' => [['accountNumber' => '123456789', 'bankCode' => '0100']]]);
Assert::same([true, true], [$unreliable->vatPayer, $unreliable->vatUnreliable]);
Assert::contains('vat_registry.checked', array_map(static fn($e) => $e->action, $s->get(AuditLog::class)->history($ctx->accountId, 'contact', $unreliable->id)));
// ruční údaj bez DIČ, nedostupný registr neblokuje uložení
$manual = $contacts->handle($ctx, null, ['name' => 'Bez DIČ', 'vatPayer' => false]);
Assert::same([false, null, null], [$manual->vatPayer, $manual->vatUnreliable, $manual->vatCheckedAt]);
$down = $contacts->handle($ctx, null, ['name' => 'Nedostupný', 'dic' => FixtureVatPayerRegistry::UnavailableDic]);
Assert::same([null, null], [$down->vatPayer, $down->vatCheckedAt]);
Assert::exception(fn() => $s->get(CheckContactVatHandler::class)->handle($ctx, $down->id), DomainError::class, 'vat_registry.unavailable');
Assert::exception(fn() => $s->get(CheckContactVatHandler::class)->handle($ctx, $manual->id), DomainError::class, 'contact.vat_check_dic');
Assert::true($s->get(CheckContactVatHandler::class)->handle($ctx, $reliable->id)->vatPayer);

$doc = static fn(array $override = []) => $override + [
	'supplierNumber' => 'FV-1', 'issueDate' => '2026-03-02', 'taxableSupplyDate' => '2026-03-02', 'receivedAt' => '2026-03-05', 'dueDate' => '2026-03-16',
	'items' => [['name' => 'Služba', 'unitPrice' => '1000.00', 'vatRate' => '21']],
];

// neplátce: odpočet se vypne, varování o ručení se neověřuje
$none = $save->handle($ctx, null, $doc(['contactId' => $unreliable->id, 'vatDeductible' => true]));
Assert::false($none->vatDeductible);
Assert::same([false, 'not_payer_company'], [($c = $check->handle($ctx, $none->id))->checked, $c->skipped]);

// plátce od 1. 3.: odpočet zůstane, DUZP před registrací ne
$s->vatPayerSince($ctx, '2026-03-01');
$payer = $save->handle($ctx, null, $doc(['contactId' => $unreliable->id, 'vatDeductible' => true]));
Assert::true($payer->vatDeductible);
Assert::false($save->handle($ctx, null, $doc(['contactId' => $reliable->id, 'taxableSupplyDate' => '2026-02-27', 'issueDate' => '2026-02-27']))->vatDeductible);
// ručení: nespolehlivý plátce, účet mimo zveřejněné
$warn = $check->handle($ctx, $payer->id);
Assert::same([true, ['unreliable', 'account_not_published'], '2025-06-10'], [$warn->checked, $warn->warnings, $warn->unreliableSince]);
$published = $save->handle($ctx, null, $doc(['contactId' => $reliable->id, 'supplierBankAccount' => ['accountNumber' => '2000145399', 'bankCode' => '0800']]));
Assert::same([], $check->handle($ctx, $published->id)->warnings);
$other = $save->handle($ctx, null, $doc(['contactId' => $reliable->id, 'supplierBankAccount' => ['accountNumber' => '19-123457', 'bankCode' => '0100']]));
Assert::same(['account_not_published'], $check->handle($ctx, $other->id)->warnings); // ukončené zveřejnění neplatí

// samovyměření: daň k přiznání, k úhradě jen základ
$rc = $save->handle($ctx, null, $doc(['supplier' => ['name' => 'Foreign Ltd.', 'country' => 'IE'], 'reverseCharge' => true]));
Assert::same(['1000.00', '210.00', '1000.00', true], [$rc->subtotal, $rc->vatTotal, $rc->total, $rc->vatDeductible]);

// identifikovaná osoba: bez odpočtu i u samovyměření
$io = $s->newTenant('Ivo Přijímací');
$s->get(App\Application\Vat\SaveVatRegistrationHandler::class)->handle($io, null, ['status' => 'identified', 'validFrom' => '2026-01-01', 'dic' => 'CZ8001011234']);
$ioRc = $s->get(SaveReceivedDocumentHandler::class)->handle($io, null, $doc(['supplier' => ['name' => 'Foreign Ltd.', 'country' => 'IE'], 'reverseCharge' => true, 'vatDeductible' => true]));
Assert::same(['210.00', '1000.00', false], [$ioRc->vatTotal, $ioRc->total, $ioRc->vatDeductible]);

// REST
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$r = $http->rest('GET', "/companies/{$ctx->companyId()}/received-documents/{$payer->id}/supplier-check", $token);
Assert::same([200, ['unreliable', 'account_not_published']], [$r['status'], $r['json']['warnings']]);
Assert::same(200, $http->rest('POST', "/contacts/{$reliable->id}/vat-check", $token)['status']);
