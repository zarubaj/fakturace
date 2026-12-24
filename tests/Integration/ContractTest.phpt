<?php

/**
 * Kontraktní test: scénář koncept → vystavení → platba proběhne přes REST, MCP i přímé volání služeb
 * se shodným výsledkem (stejné DTO kromě id, časů a hashe). Problem+json a idempotence REST, chyby MCP.
 */

declare(strict_types=1);

use App\Application\Invoice\CreateInvoiceDraftHandler;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$input = [
	'customer' => ['name' => 'Kontrakt s.r.o.', 'ico' => '12345678', 'city' => 'Ostrava'],
	'issueDate' => '2026-03-01',
	'dueDate' => '2026-03-15',
	'items' => [
		['name' => 'Analýza', 'quantity' => '2.5', 'unit' => 'h', 'unitPrice' => '1500.00'],
		['name' => 'Licence', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '999.90'],
	],
];
$normalize = static function (array $invoice): array {
	unset($invoice['id'], $invoice['companyId'], $invoice['contentHash'], $invoice['pdfFileId'], $invoice['issuedAt'], $invoice['createdAt'], $invoice['updatedAt'],
		$invoice['paymentMethodId'], $invoice['bankAccountId'], $invoice['numberSeriesId'], $invoice['categoryId']);
	$invoice['payments'] = array_map(static function (array $p): array {
		unset($p['id'], $p['bankAccountId'], $p['paymentMethodId']);
		return $p;
	}, $invoice['payments']);
	return $invoice;
};

// 1) přímo službami
$ctx = $s->newTenant();
$direct = $s->get(CreateInvoiceDraftHandler::class)->handle($ctx, $input);
$s->get(IssueInvoiceHandler::class)->handle($ctx, $direct->id);
$direct = $s->get(RecordPaymentHandler::class)->handle($ctx, $direct->id, ['amount' => '4000.00', 'paidOn' => '2026-03-02'])->toArray();

// 2) REST
$ctxRest = $s->newTenant();
$token = $oauth->clientCredentialsToken($ctxRest);
$c = $ctxRest->companyId();
$created = $http->rest('POST', "/companies/$c/invoices", $token, $input);
Assert::same(201, $created['status'], $created['body']);
$id = $created['json']['id'];
$issue = $http->rest('POST', "/companies/$c/invoices/$id/issue", $token, [], ['Idempotency-Key' => 'issue-1']);
Assert::same(200, $issue['status'], $issue['body']);
// stejný Idempotency-Key vrátí původní odpověď, nic znovu nevystaví
$replay = $http->rest('POST', "/companies/$c/invoices/$id/issue", $token, [], ['Idempotency-Key' => 'issue-1']);
Assert::same(200, $replay['status']);
Assert::same('true', $replay['headers']['idempotent-replayed'] ?? null);
Assert::same($issue['json']['number'], $replay['json']['number']);
$paid = $http->rest('POST', "/companies/$c/invoices/$id/payments", $token, ['amount' => '4000.00', 'paidOn' => '2026-03-02'], ['Idempotency-Key' => 'pay-1']);
Assert::same(201, $paid['status'], $paid['body']);
Assert::same(201, $http->rest('POST', "/companies/$c/invoices/$id/payments", $token, ['amount' => '4000.00', 'paidOn' => '2026-03-02'], ['Idempotency-Key' => 'pay-1'])['status']);
Assert::same(422, $http->rest('POST', "/companies/$c/invoices/$id/payments", $token, ['amount' => '1.00'], ['Idempotency-Key' => 'pay-1'])['status']);
// klíč patří klientovi a uživateli: jiná aplikace téhož účtu se stejným klíčem nedostane cizí uloženou odpověď
$otherToken = $oauth->clientCredentialsToken($ctxRest);
$otherId = $http->rest('POST', "/companies/$c/invoices", $otherToken, $input)['json']['id'];
$other = $http->rest('POST', "/companies/$c/invoices/$otherId/issue", $otherToken, [], ['Idempotency-Key' => 'issue-1']);
Assert::same(200, $other['status'], $other['body']);
Assert::null($other['headers']['idempotent-replayed'] ?? null);
Assert::same($otherId, $other['json']['id']);
// tělo nad limit (Content-Length) odmítne už adaptér, bez čtení a dekódování
$big = $http->rest('POST', "/companies/$c/invoices", $token, [], ['Content-Length' => (string) (64 * 1024 * 1024)]);
Assert::same(413, $big['status']);
// nečíselná délka (podvržená hlavička) také
Assert::same(413, $http->rest('POST', "/companies/$c/invoices", $token, [], ['Content-Length' => '-1'])['status']);
$rest = $http->rest('GET', "/companies/$c/invoices/$id", $token)['json'];
Assert::count(1, $rest['payments']);
Assert::equal($normalize($direct), $normalize($rest));

// problem+json: validace 422, změna vystaveného 409, nenalezeno 404, neznámý endpoint 404, špatný JSON 400
$bad = $http->rest('POST', "/companies/$c/invoices", $token, ['items' => [['name' => 'X', 'unitPrice' => '1,5']]]);
Assert::same(422, $bad['status']);
Assert::same('application/problem+json', $bad['headers']['content-type']);
Assert::same('items.0.unitPrice', $bad['json']['errors'][0]['field']);
// vystavená neodeslaná faktura jde upravit (200), po označení „odesláno“ je zamčená (409)
Assert::same(200, $http->rest('PUT', "/companies/$c/invoices/$id", $token, $input)['status']);
Assert::same(200, $http->rest('POST', "/companies/$c/invoices/$id/mark-sent", $token, [])['status']);
Assert::same(409, $http->rest('PUT', "/companies/$c/invoices/$id", $token, $input)['status']);
Assert::same(404, $http->rest('GET', "/companies/$c/invoices/999999", $token)['status']);
Assert::same(404, $http->rest('GET', '/nic', $token)['status']);
Assert::same(200, $http->rest('GET', "/companies/$c/invoices/$id/pdf", $token)['status']);
$openapi = $http->rest('GET', '/openapi.json', null);
Assert::same('3.1.0', $openapi['json']['openapi']);
Assert::true(isset($openapi['json']['paths']['/api/v1/companies/{companyId}/invoices/{id}/issue']['post']));

// 3) MCP
$ctxMcp = $s->newTenant();
$token = $oauth->clientCredentialsToken($ctxMcp);
$c = $ctxMcp->companyId();
$init = $http->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
	'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1'],
]], $token);
Assert::same(200, $init['status'], $init['body']);
$session = $init['headers']['mcp-session-id'] ?? null;
Assert::type('string', $session);
$http->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $session);
$call = static function (string $name, array $args) use ($http, $token, $session): array {
	static $n = 10;
	$r = $http->mcp(['jsonrpc' => '2.0', 'id' => ++$n, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $args]], $token, $session);
	return $r['json']['result'] ?? throw new LogicException($r['body']);
};
$tools = $http->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $token, $session)['json']['result']['tools'];
$names = array_column($tools, 'name');
foreach (['list_companies', 'list_invoices', 'get_invoice', 'create_invoice_draft', 'update_invoice', 'issue_invoice', 'cancel_invoice',
	'send_invoice_email', 'mark_invoice_sent', 'unlock_invoice', 'get_mail_settings', 'update_mail_template', 'preview_mail_template',
	'record_payment', 'delete_payment', 'get_invoice_pdf', 'preview_next_number', 'list_contacts', 'create_contact', 'update_contact',
	'get_company_settings', 'update_company_settings', 'list_number_series', 'list_units', 'list_payment_methods', 'list_bank_accounts'] as $tool) {
	Assert::contains($tool, $names);
}
$byName = array_column($tools, null, 'name');
Assert::true($byName['issue_invoice']['annotations']['destructiveHint']);
Assert::true($byName['cancel_invoice']['annotations']['destructiveHint']);
Assert::same(['companyId'], array_values(array_intersect(['companyId'], $byName['create_invoice_draft']['inputSchema']['required'])));

$draft = $call('create_invoice_draft', ['companyId' => $c] + $input);
$mid = $draft['structuredContent']['id'];
$next = $call('preview_next_number', ['companyId' => $c, 'id' => $draft['structuredContent']['numberSeriesId'], 'issueDate' => '2026-03-01']);
Assert::same('2611000001', $next['structuredContent']['number']);
$call('issue_invoice', ['companyId' => $c, 'id' => $mid]);
$call('record_payment', ['companyId' => $c, 'id' => $mid, 'amount' => '4000.00', 'paidOn' => '2026-03-02']);
$mcp = $call('get_invoice', ['companyId' => $c, 'id' => $mid])['structuredContent'];
Assert::equal($normalize($direct), $normalize($mcp));
// chyba služby → isError s problem detail
$call('mark_invoice_sent', ['companyId' => $c, 'id' => $mid]);
$err = $call('update_invoice', ['companyId' => $c, 'id' => $mid] + $input);
Assert::true($err['isError']);
Assert::same(409, $err['structuredContent']['status']);
// PDF jako resource (base64)
$pdf = $call('get_invoice_pdf', ['companyId' => $c, 'id' => $mid]);
Assert::same('application/pdf', $pdf['content'][1]['resource']['mimeType']);
Assert::same('%PDF', substr((string) base64_decode($pdf['content'][1]['resource']['blob']), 0, 4));
// resource invoice://
$res = $http->mcp(['jsonrpc' => '2.0', 'id' => 99, 'method' => 'resources/read', 'params' => ['uri' => "invoice://$c/$mid"]], $token, $session)['json'];
Assert::same('2611000001', json_decode($res['result']['contents'][0]['text'], true)['number']);
// MCP session patří principalu, který ji otevřel: token jiného účtu s cizím Mcp-Session-Id dostane 404
$foreign = $http->mcp(['jsonrpc' => '2.0', 'id' => 100, 'method' => 'tools/list'], $oauth->clientCredentialsToken($s->newTenant('Cizí')), $session);
Assert::same(404, $foreign['status'], $foreign['body']);
Assert::same(200, $http->mcp(['jsonrpc' => '2.0', 'id' => 101, 'method' => 'tools/list'], $token, $session)['status']);

// audit: kanál api / mcp a klient
$conn = $s->get(Doctrine\ORM\EntityManagerInterface::class)->getConnection();
Assert::same(['api'], array_values(array_unique($conn->fetchFirstColumn("SELECT channel FROM audit_log WHERE account_id = ? AND action LIKE 'document.%'", [$ctxRest->accountId]))));
Assert::same(['mcp'], array_values(array_unique($conn->fetchFirstColumn("SELECT channel FROM audit_log WHERE account_id = ? AND action LIKE 'document.%'", [$ctxMcp->accountId]))));
Assert::notNull($conn->fetchOne("SELECT oauth_client_id FROM audit_log WHERE account_id = ? AND action = 'document.issued'", [$ctxMcp->accountId]));
