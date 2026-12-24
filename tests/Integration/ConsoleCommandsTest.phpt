<?php

/**
 * Konzolové příkazy pro provoz (cron a správa): recurring:run (denní vystavení pravidelných dokladů, návratový kód
 * při chybě), pdf:regenerate (jeden doklad, chybějící soubory, bez volby), company:create a oauth:client-create
 * (výstup i chyby validace).
 */

declare(strict_types=1);

use App\Application\Contact\DeactivateContactHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Recurring\ListRecurringDocumentsQuery;
use App\Application\Recurring\SaveRecurringDocumentHandler;
use App\Infrastructure\Console\CompanyCreateCommand;
use App\Infrastructure\Console\OAuthClientCreateCommand;
use App\Infrastructure\Console\PdfRegenerateCommand;
use App\Infrastructure\Console\RecurringRunCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-25 06:00:00');
$ctx = $s->newTenant('Konzole Test');


// --- recurring:run ---------------------------------------------------------------------------------------
$contactId = $s->get(SaveContactHandler::class)->handle($ctx, null, ['name' => 'Předplatitel s.r.o.', 'street' => 'Stará 1', 'city' => 'Brno'])->id;
$recurring = $s->get(SaveRecurringDocumentHandler::class)->handle($ctx, null, [
	'name' => 'Hosting', 'contactId' => $contactId, 'outputType' => 'invoice', 'startsOn' => '2026-04-01',
	'issueOffsetDays' => 5, 'dueDays' => 14, 'items' => [['name' => 'Hosting {mesic} {rok}', 'unitPrice' => '990']],
]);
$run = new CommandTester($s->get(RecurringRunCommand::class));

Assert::same(Command::INVALID, $run->execute(['--date' => '27. 3. 2026']));
Assert::contains('YYYY-MM-DD', $run->getDisplay());

// den před vystavením nic, v den vystavení (1. 4. − 5 dní) jeden doklad, opakovaný běh už nic
Assert::same(Command::SUCCESS, $run->execute(['--date' => '2026-03-26', '--company' => (string) $ctx->companyId()]));
Assert::contains('vystaveno dokladů: 0', $run->getDisplay());
Assert::same(Command::SUCCESS, $run->execute(['--date' => '2026-03-27', '--company' => (string) $ctx->companyId()]));
Assert::contains('vystaveno dokladů: 1, chyb: 0', $run->getDisplay());
Assert::same(Command::SUCCESS, $run->execute(['--date' => '2026-03-27', '--company' => (string) $ctx->companyId()]));
Assert::contains('vystaveno dokladů: 0', $run->getDisplay());
Assert::same(1, $s->get(ListRecurringDocumentsQuery::class)->get($ctx, $recurring->id)->occurrences);

// chyba šablony (neaktivní kontakt) = návratový kód 1, aby ji cron ohlásil
$s->get(DeactivateContactHandler::class)->handle($ctx, $contactId);
Assert::same(Command::FAILURE, $run->execute(['--date' => '2026-04-26', '--company' => (string) $ctx->companyId()]));
Assert::contains('chyb: 1', $run->getDisplay());


// --- pdf:regenerate --------------------------------------------------------------------------------------
$invoice = $s->issued($ctx);
$pdf = new CommandTester($s->get(PdfRegenerateCommand::class));
Assert::same(Command::INVALID, $pdf->execute([]));
Assert::same(Command::SUCCESS, $pdf->execute(['--document' => (string) $invoice->id]));
Assert::same('Vygenerováno PDF: 1 (doklady ' . $invoice->id . ')', trim($pdf->getDisplay()));
Assert::same(Command::SUCCESS, $pdf->execute(['--missing' => true]));
Assert::notContains((string) $invoice->id, $pdf->getDisplay()); // soubor existuje


// --- company:create --------------------------------------------------------------------------------------
$company = new CommandTester($s->get(CompanyCreateCommand::class));
Assert::same(Command::SUCCESS, $company->execute(['--account' => (string) $ctx->accountId, '--name' => 'Druhá firma', '--ico' => '27074358', '--street' => 'Nová 2', '--city' => 'Ostrava', '--zip' => '70200']));
Assert::match('~Firma Druhá firma založena \(ID \d+\)\.~', trim($company->getDisplay()));
Assert::same(Command::FAILURE, $company->execute(['--account' => (string) $ctx->accountId]));
Assert::contains('name:', $company->getDisplay());


// --- oauth:client-create ---------------------------------------------------------------------------------
$client = new CommandTester($s->get(OAuthClientCreateCommand::class));
Assert::same(Command::SUCCESS, $client->execute(['--account' => (string) $ctx->accountId, '--name' => 'Účetní systém', '--confidential' => true, '--scope' => ['invoices:read']]));
Assert::match("~client_id: \\S+\nclient_secret: \\S+~", trim($client->getDisplay()));
Assert::same(Command::SUCCESS, $client->execute(['--account' => (string) $ctx->accountId, '--name' => 'Desktop', '--redirect-uri' => ['http://127.0.0.1:8123/callback']]));
Assert::notContains('client_secret', $client->getDisplay());
Assert::same(Command::FAILURE, $client->execute(['--account' => (string) $ctx->accountId, '--name' => '']));
