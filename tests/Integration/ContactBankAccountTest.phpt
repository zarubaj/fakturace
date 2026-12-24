<?php

/** Bankovní účty kontaktu (více účtů, výchozí, IBAN, vyhledání podle protiúčtu, učení) a pokladna jako typ účtu firmy. */

declare(strict_types=1);

use App\Application\Company\ListBankAccountsQuery;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Contact\ListContactsQuery;
use App\Application\Contact\SaveContactHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Contact\ContactRepository;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');
$ctx = $s->newTenant();
$other = $s->newTenant('Jiný účet');
$save = $s->get(SaveContactHandler::class);

$contact = $save->handle($ctx, null, ['name' => 'Dodavatel s.r.o.', 'bankAccounts' => [
	['accountNumber' => '000019-2000145399', 'bankCode' => '0800'],
	['iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX', 'isDefault' => true],
	['accountNumber' => '19-2000145399', 'bankCode' => '0800'], // duplicita
]]);
Assert::count(2, $contact->bankAccounts);
// výchozí první; tuzemský účet normalizovaný a s dopočítaným IBAN
Assert::same('DE89370400440532013000', $contact->bankAccounts[0]->formatted);
Assert::true($contact->bankAccounts[0]->isDefault);
Assert::same('19-2000145399/0800', $contact->bankAccounts[1]->formatted);
Assert::same('CZ6508000000192000145399', $contact->bankAccounts[1]->iban);

// úprava bez bankAccounts účty nemění, prázdný seznam je smaže
Assert::count(2, $save->handle($ctx, $contact->id, ['name' => 'Dodavatel s.r.o.'])->bankAccounts);
Assert::exception(fn() => $save->handle($ctx, $contact->id, ['name' => 'X', 'bankAccounts' => [['accountNumber' => '123456']]]), ValidationFailed::class);

// vyhledání podle protiúčtu (zápis z výpisu bez úvodních nul) a IBAN; jiný účet aplikace nic nenajde
$repo = $s->get(ContactRepository::class);
Assert::same([$contact->id], array_map(fn($c) => $c->getId(), $repo->findByBankAccount($ctx->accountId, '19-2000145399', '0800')));
Assert::same([$contact->id], array_map(fn($c) => $c->getId(), $repo->findByBankAccount($ctx->accountId, null, null, 'DE89 3704 0044 0532 0130 00')));
Assert::same([], $repo->findByBankAccount($ctx->accountId, '19-2000145399', '0100'));
Assert::same([], $repo->findByBankAccount($other->accountId, '19-2000145399', '0800'));

// učení protiúčtu: přidá jen nový účet
$entity = $repo->get($ctx->accountId, $contact->id);
Assert::false($entity->learnBankAccount('19-2000145399', '0800'));
Assert::true($entity->learnBankAccount('2900692638', '2010'));
$s->get(App\Application\Shared\Transaction::class)->flush();
Assert::count(3, $s->get(ListContactsQuery::class)->get($ctx, $contact->id)->bankAccounts);

$empty = $save->handle($ctx, $contact->id, ['name' => 'Dodavatel s.r.o.', 'bankAccounts' => []]);
Assert::count(0, $empty->bankAccounts);

// pokladna: bez čísla účtu, bez párování; bankovní účet číslo potřebuje
$cash = $s->get(SaveBankAccountHandler::class)->handle($ctx, null, ['name' => 'Pokladna', 'type' => 'cash', 'pairingEnabled' => true]);
Assert::same('cash', $cash->type);
Assert::null($cash->accountNumber);
Assert::false($cash->pairingEnabled);
Assert::same('', $cash->formatted());
$e = Assert::exception(fn() => $s->get(SaveBankAccountHandler::class)->handle($ctx, null, ['name' => 'Banka']), ValidationFailed::class);
Assert::same(['accountNumber', 'bankCode'], array_map(fn($x) => $x->field, $e->errors));
Assert::count(2, $s->get(ListBankAccountsQuery::class)->handle($ctx));
// nová faktura pokladnu jako účet nevybere
Assert::notSame($cash->id, $s->draft($ctx)->bankAccountId);
