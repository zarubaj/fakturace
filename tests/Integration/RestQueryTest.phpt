<?php

/**
 * REST: parametry query (GET) se převádějí podle schématu vstupu operace – celá čísla (id, rok, měsíc, stránka,
 * počet), logické hodnoty (true/false/1/0), prázdná hodnota = neuvedeno; nepřevoditelná hodnota je chyba pole (422).
 */

declare(strict_types=1);

use App\Application\Recurring\SaveRecurringDocumentHandler;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-20 10:00:00');
$ctx = $s->newTenant('Jana Dotazová');
$account = $s->bankAccount($ctx);
for ($i = 0; $i < 3; $i++) {
	$s->issued($ctx);
}
$contactId = $s->contact($ctx);
$template = $s->get(SaveRecurringDocumentHandler::class)->handle($ctx, null, [
	'name' => 'Předplatné', 'contactId' => $contactId, 'outputType' => 'proforma', 'startsOn' => '2026-04-01',
	'items' => [['name' => 'Předplatné {mesic}', 'unitPrice' => '100']],
]);

$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$c = "/companies/{$ctx->companyId()}";
$get = static function (string $path) use ($http, $token): array {
	$response = $http->rest('GET', $path, $token);
	return [$response['status'], $response['json'], $response['body']];
};

// celá čísla a logické hodnoty z query
[$status, $json, $body] = $get("$c/invoices?page=2&limit=2&year=2026&overdue=false&sent=0");
Assert::same(200, $status, $body);
Assert::same([3, 2, 2, 1], [$json['total'], $json['page'], $json['limit'], count($json['items'])]);
[$status, $json, $body] = $get("$c/recurring-documents/{$template->id}/preview?count=2");
Assert::same(200, $status, $body);
Assert::same(['Předplatné duben', 'Předplatné květen'], array_column($json, 'firstItem'));
[$status, , $body] = $get("$c/finance/journal?year=2026&month=3&bankAccountId=$account");
Assert::same(200, $status, $body);
[$status, , $body] = $get("$c/bank-transactions?bankAccountId=$account&page=1");
Assert::same(200, $status, $body);

// prázdná hodnota = neuvedeno (formulář s prázdným polem)
[$status, $json, $body] = $get("$c/invoices?year=&overdue=");
Assert::same(200, $status, $body);
Assert::same(3, $json['total']);

// nepřevoditelná hodnota a hodnota mimo rozsah = chyba pole
[$status, $json] = $get("$c/invoices?page=abc");
Assert::same([422, 'page'], [$status, $json['errors'][0]['field']]);
[$status, $json] = $get("$c/invoices?overdue=snad");
Assert::same([422, 'overdue'], [$status, $json['errors'][0]['field']]);
[$status, $json] = $get("$c/recurring-documents/{$template->id}/preview?count=99");
Assert::same([422, 'count'], [$status, $json['errors'][0]['field']]);
