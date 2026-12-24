<?php

/**
 * Banka nad DB: import výpisu ABO (fiktivní fixture), deduplikace opakovaného importu, automatické párování
 * (VS + přesná zbývající částka, jen se zapnutým párováním), ruční přiřazení a jeho zrušení, jedna transakce
 * na více faktur, ignorování, dodatečné párování, chyby účtu/formátu, izolace tenantů, kontrakt REST/MCP a scopes bank:*.
 */

declare(strict_types=1);

use App\Application\Bank\AssignBankTransactionHandler;
use App\Application\Bank\GetBankTransactionQuery;
use App\Application\Bank\IgnoreBankTransactionHandler;
use App\Application\Bank\ImportBankStatementHandler;
use App\Application\Bank\ListBankStatementImportsQuery;
use App\Application\Bank\ListBankTransactionsQuery;
use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Bank\UnassignBankTransactionHandler;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Invoice\DeletePaymentHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Audit\AuditChannel;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$file = base64_encode((string) file_get_contents(__DIR__ . '/../Fixtures/bank/abo-mbank.gpc'));
$import = static fn(TenantContext $ctx, array $in = []) => $s->get(ImportBankStatementHandler::class)->handle($ctx, $in + ['content' => $file, 'filename' => 'vypis.gpc']);
$list = static fn(TenantContext $ctx, array $f = []) => $s->get(ListBankTransactionsQuery::class)->handle($ctx, $f);
$byExternal = static function (TenantContext $ctx, string $externalId) use ($list) {
	foreach ($list($ctx, ['limit' => 100])->items as $t) {
		if ($t->externalId === $externalId) {
			return $t;
		}
	}
	throw new LogicException("Pohyb $externalId nenalezen.");
};
$detail = static fn(TenantContext $ctx, int $id) => $s->get(GetBankTransactionQuery::class)->handle($ctx, $id);
$assign = static fn(TenantContext $ctx, int $id, array $in) => $s->get(AssignBankTransactionHandler::class)->handle($ctx, $id, $in);
$invoice = static fn(TenantContext $ctx, int $id) => $s->get(GetInvoiceQuery::class)->handle($ctx, $id);
$enablePairing = static function (TenantContext $ctx, int $accountId, bool $enabled) use ($s): void {
	$s->get(SaveBankAccountHandler::class)->handle($ctx, $accountId, [
		'name' => 'mBank', 'accountNumber' => '670100-2212345678', 'bankCode' => '6210', 'isDefault' => true, 'pairingEnabled' => $enabled,
	]);
};

$s->clock()->set('2026-03-01 10:00:00');
$ctx = $s->newTenant('Jana Testovací', bankAccount: false);
$accountId = $s->bankAccount($ctx);
$enablePairing($ctx, $accountId, true);
$a = $s->issued($ctx); // 10 000, VS 2611000001
$b = $s->issued($ctx); // 10 000, VS 2611000002
$c = $s->issued($ctx, ['items' => [['name' => 'Audit', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '15000.00']]]); // 15 000
Assert::same(['2611000001', '2611000002', '2611000003'], [$a->variableSymbol, $b->variableSymbol, $c->variableSymbol]);

// import: účet podle čísla ve výpisu, 5 nových pohybů, 1 automaticky spárovaný (VS + přesná částka)
$s->clock()->set('2026-04-01 09:00:00');
$r = $import($ctx);
Assert::same('abo', $r->format);
Assert::same([5, 0, 1], [$r->importedCount, $r->duplicateCount, $r->matchedCount]);
Assert::count(1, $r->imports);
$i = $r->imports[0];
Assert::same([$accountId, '3', '2026-03-01', '2026-03-31', '50000.00', '78049.50', 'vypis.gpc'],
	[$i->bankAccountId, $i->statementNumber, $i->periodFrom, $i->periodTo, $i->openingBalance, $i->closingBalance, $i->filename]);

$t1 = $byExternal($ctx, '5001');
Assert::same(['matched', '10000.00', '0.00', '2611000001', '2001234567', '2010', '0308'],
	[$t1->matchStatus, $t1->assignedAmount, $t1->unassignedAmount, $t1->variableSymbol, $t1->counterpartyAccount, $t1->counterpartyBankCode, $t1->constantSymbol]);
Assert::same('Faktura 2611000001 – díky, Kvído', $t1->message);
Assert::same($i->id, $t1->importId);
$aDto = $invoice($ctx, $a->id);
Assert::same('paid', $aDto->paymentStatus);
Assert::same('2026-03-05', $aDto->payments[0]->paidOn);
Assert::same($t1->id, $aDto->payments[0]->bankTransactionId);
Assert::true($aDto->payments[0]->fromBankTransaction);
Assert::same($a->paymentMethodId, $aDto->payments[0]->paymentMethodId);
Assert::same(['unmatched', '-1250.50'], [$byExternal($ctx, '5002')->matchStatus, $byExternal($ctx, '5002')->amount]);
Assert::same('unmatched', $byExternal($ctx, '5003')->matchStatus); // 4 000 ≠ zbývajících 10 000 → jen kandidát
Assert::same('unmatched', $byExternal($ctx, '5005')->matchStatus); // storno debetu = příchozí

// opakovaný import: vše duplicitní, nic nového
$r2 = $import($ctx, ['bankAccountId' => $accountId, 'format' => 'abo']);
Assert::same([0, 5, 0], [$r2->importedCount, $r2->duplicateCount, $r2->matchedCount]);
Assert::count(5, $list($ctx)->items);
Assert::same([$r2->imports[0]->id, $i->id], array_map(static fn($x) => $x->id, $s->get(ListBankStatementImportsQuery::class)->handle($ctx)));

// filtry
Assert::same(3, $list($ctx, ['status' => 'unmatched', 'direction' => 'in'])->total); // 5003, 5004, 5005
Assert::same(['5002'], array_map(static fn($t) => $t->externalId, $list($ctx, ['direction' => 'out'])->items));
Assert::same(['5001'], array_map(static fn($t) => $t->externalId, $list($ctx, ['query' => 'kvido'])->items));
Assert::same(5, $list($ctx, ['importId' => $i->id])->total);
Assert::same(0, $list($ctx, ['importId' => $r2->imports[0]->id])->total);
Assert::same(['5004', '5003'], array_map(static fn($t) => $t->externalId, $list($ctx, ['from' => '2026-03-10', 'to' => '2026-03-15'])->items));

// kandidáti: shoda VS nahoře, pak částka
$t3 = $byExternal($ctx, '5003');
$d3 = $detail($ctx, $t3->id);
Assert::same([$b->id, $c->id], array_map(static fn($x) => $x->documentId, $d3->candidates)); // A je zaplacená
Assert::true($d3->candidates[0]->variableSymbolMatch);
Assert::false($d3->candidates[0]->amountMatch);
$t4 = $byExternal($ctx, '5004');
$d4 = $detail($ctx, $t4->id);
Assert::same($c->id, $d4->candidates[0]->documentId);
Assert::true($d4->candidates[0]->amountMatch);

// ruční přiřazení: výchozí částka = zbytek transakce (≤ nedoplatek)
$d3 = $assign($ctx, $t3->id, ['documentId' => $b->id]);
Assert::same('matched', $d3->transaction->matchStatus);
Assert::same([[$b->id, '4000.00', 'partially_paid']], array_map(static fn($p) => [$p->documentId, $p->amount, $p->paymentStatus], $d3->payments));
Assert::same([], $d3->candidates);

// jedna transakce na více faktur: 10 000 na C, zbytek 5 000 na B (nedoplatek 6 000)
$d4 = $assign($ctx, $t4->id, ['documentId' => $c->id, 'amount' => '10000.00']);
Assert::same(['partial', '5000.00'], [$d4->transaction->matchStatus, $d4->transaction->unassignedAmount]);
$e = Assert::exception(fn() => $assign($ctx, $t4->id, ['documentId' => $b->id, 'amount' => '5000.01']), ValidationFailed::class);
Assert::same(['amount', 'bank.assign.exceeds_transaction'], [$e->errors[0]->field, $e->errors[0]->code]);
$d4 = $assign($ctx, $t4->id, ['documentId' => $b->id]);
Assert::same('matched', $d4->transaction->matchStatus);
Assert::same('1000.00', $invoice($ctx, $b->id)->remainingAmount);
$e = Assert::exception(fn() => $assign($ctx, $t4->id, ['documentId' => $b->id]), ValidationFailed::class);
Assert::same('bank.assign.fully_assigned', $e->errors[0]->code);

// platbu z výpisu nejde smazat jako ruční, jen zrušit přiřazení
$cPayment = $invoice($ctx, $c->id)->payments[0];
Assert::exception(fn() => $s->get(DeletePaymentHandler::class)->handle($ctx, $cPayment->id, $c->id), DomainError::class, 'payment.linked_to_transaction');
$d4 = $s->get(UnassignBankTransactionHandler::class)->handle($ctx, $t4->id, $cPayment->id);
Assert::same(['partial', '10000.00'], [$d4->transaction->matchStatus, $d4->transaction->unassignedAmount]);
Assert::same('unpaid', $invoice($ctx, $c->id)->paymentStatus);
Assert::exception(fn() => $s->get(UnassignBankTransactionHandler::class)->handle($ctx, $t3->id, $invoice($ctx, $b->id)->payments[1]->id), NotFound::class);

// ignorování; odchozí ani ignorovanou nejde přiřadit
$t5 = $byExternal($ctx, '5005');
$ignore = $s->get(IgnoreBankTransactionHandler::class);
Assert::same('ignored', $ignore->handle($ctx, $t5->id, ['ignored' => true])->transaction->matchStatus);
Assert::same([], $detail($ctx, $t5->id)->candidates);
Assert::exception(fn() => $assign($ctx, $t5->id, ['documentId' => $c->id]), DomainError::class, 'bank.assign.ignored');
Assert::same('unmatched', $ignore->handle($ctx, $t5->id, ['ignored' => false])->transaction->matchStatus);
Assert::exception(fn() => $ignore->handle($ctx, $t4->id, ['ignored' => true]), DomainError::class, 'bank.ignore.has_payments');
$t2 = $byExternal($ctx, '5002');
// odchozí pohyb se páruje jen s přijatými doklady (vydaná faktura „neexistuje“) a jde označit jako nesouvisející
Assert::same('documentId', Assert::exception(fn() => $assign($ctx, $t2->id, ['documentId' => $c->id]), ValidationFailed::class)->errors[0]->field);
Assert::same('ignored', $ignore->handle($ctx, $t2->id, ['ignored' => true])->transaction->matchStatus);
$ignore->handle($ctx, $t2->id, ['ignored' => false]);
$e = Assert::exception(fn() => $assign($ctx, $t5->id, ['documentId' => 999999]), ValidationFailed::class);
Assert::same('documentId', $e->errors[0]->field);

// audit
$conn = $s->get(Doctrine\ORM\EntityManagerInterface::class)->getConnection();
$actions = $conn->fetchFirstColumn('SELECT action FROM audit_log WHERE account_id = ? ORDER BY id', [$ctx->accountId]);
foreach (['bank_statement.imported', 'payment.matched', 'payment.assigned', 'payment.unassigned', 'bank_transaction.ignored', 'bank_transaction.unignored'] as $action) {
	Assert::contains($action, $actions);
}

// bez párování: import nic nepřiřadí, dodatečné „Spárovat“ ano
$other = $s->newTenant('Druhá OSVČ');
$otherInvoice = $s->issued($other); // vlastní řada → VS 2611000001
$ro = $import($other);
Assert::same([5, 1, 0], [$ro->importedCount, count($ro->imports), $ro->matchedCount]);
Assert::same('unpaid', $invoice($other, $otherInvoice->id)->paymentStatus);
$m = $s->get(MatchBankTransactionsHandler::class)->handle($other);
Assert::same([5, 1], [$m->checkedCount, $m->matchedCount]); // 5001–5005 (i odchozí 5002 – páruje se s přijatými doklady)
Assert::same('paid', $invoice($other, $otherInvoice->id)->paymentStatus);

// izolace tenantů: stejné external_id u jiného účtu je nová transakce; cizí pohyb 404
Assert::count(5, $list($other)->items);
Assert::exception(fn() => $detail($other, $t1->id), NotFound::class);
Assert::exception(fn() => $assign($other, $t5->id, ['documentId' => $otherInvoice->id]), NotFound::class);
Assert::exception(fn() => $assign($ctx, $t5->id, ['documentId' => $otherInvoice->id]), ValidationFailed::class);
Assert::exception(fn() => $list($other->withCompany($ctx->companyId())), NotFound::class);

// chyby: účet z výpisu není ve firmě, vybraný účet nesedí, poškozený obsah, neznámý formát
$noAccount = $s->newTenant('Bez účtu', bankAccount: false);
$wrongId = $s->get(SaveBankAccountHandler::class)->handle($noAccount, null, ['name' => 'Jiná banka', 'accountNumber' => '2000145399', 'bankCode' => '0800'])->id;
$e = Assert::exception(fn() => $import($noAccount), ValidationFailed::class);
Assert::same(['bankAccountId', 'bank.import.account_not_found', '670100-2212345678'], [$e->errors[0]->field, $e->errors[0]->code, $e->errors[0]->params['account']]);
$e = Assert::exception(fn() => $import($noAccount, ['bankAccountId' => $wrongId]), ValidationFailed::class);
Assert::same('bank.import.account_mismatch', $e->errors[0]->code);
Assert::same('base64', Assert::exception(fn() => $import($noAccount, ['content' => '***']), ValidationFailed::class)->errors[0]->code);
Assert::same('bank.import.format_not_detected', Assert::exception(fn() => $import($noAccount, ['content' => base64_encode("a;b\n1;2\n")]), ValidationFailed::class)->errors[0]->code);
Assert::same('format', Assert::exception(fn() => $import($noAccount, ['format' => 'csv']), ValidationFailed::class)->errors[0]->field);
$e = Assert::exception(fn() => $import($noAccount, ['content' => base64_encode(substr(base64_decode($file), 0, 450))]), ValidationFailed::class);
Assert::same(['content', 'bank.parse.line_too_short', 4], [$e->errors[0]->field, $e->errors[0]->code, $e->errors[0]->params['line']]);
Assert::same(0, (int) $conn->fetchOne('SELECT COUNT(*) FROM bank_statement_import WHERE company_id = ?', [$noAccount->companyId()]));

// scopes
$readOnly = new TenantContext($ctx->accountId, $ctx->userId, $ctx->companyId(), AuditChannel::Api, null, ['bank:read']);
Assert::count(5, $list($readOnly)->items);
Assert::exception(fn() => $import($readOnly), Forbidden::class);
Assert::exception(fn() => $assign(new TenantContext($ctx->accountId, $ctx->userId, $ctx->companyId(), AuditChannel::Api, null, ['bank:read', 'bank:write']),
	$t5->id, ['documentId' => $c->id]), Forbidden::class); // chybí payments:write

// REST a MCP
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$token = $oauth->clientCredentialsToken($ctx);
$cid = $ctx->companyId();
$post = $http->rest('POST', "/companies/$cid/bank-statements", $token, ['content' => $file, 'filename' => 'api.gpc']);
Assert::same(201, $post['status'], $post['body']);
Assert::same([0, 5], [$post['json']['importedCount'], $post['json']['duplicateCount']]);
Assert::same(422, $http->rest('POST', "/companies/$cid/bank-statements", $token, ['content' => base64_encode('x')])['status']);
$rest = $http->rest('GET', "/companies/$cid/bank-transactions?status=unmatched", $token);
Assert::same(200, $rest['status'], $rest['body']);
Assert::equal($list($ctx, ['status' => 'unmatched'])->toArray(static fn($t) => $t->toArray()), $rest['json']);
$get = $http->rest('GET', "/companies/$cid/bank-transactions/{$t5->id}", $token);
Assert::equal($detail($ctx, $t5->id)->toArray(), $get['json']);
$patch = $http->rest('PATCH', "/companies/$cid/bank-transactions/{$t5->id}", $token, ['ignored' => true]);
Assert::same('ignored', $patch['json']['transaction']['matchStatus']);
$http->rest('PATCH', "/companies/$cid/bank-transactions/{$t5->id}", $token, ['ignored' => false]);
$cInvoice = $s->issued($ctx, ['items' => [['name' => 'Drobnost', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '300.00']]]);
$assigned = $http->rest('POST', "/companies/$cid/bank-transactions/{$t5->id}/payments", $token, ['documentId' => $cInvoice->id]);
Assert::same(201, $assigned['status'], $assigned['body']);
Assert::same('matched', $assigned['json']['transaction']['matchStatus']);
$paymentId = $assigned['json']['payments'][0]['paymentId'];
Assert::same(422, $http->rest('POST', "/companies/$cid/bank-transactions/{$t2->id}/payments", $token, ['documentId' => $cInvoice->id])['status']); // odchozí pohyb: vydaná faktura není kandidát (documentId)
Assert::same(200, $http->rest('DELETE', "/companies/$cid/bank-transactions/{$t5->id}/payments/$paymentId", $token)['status']);
Assert::same(200, $http->rest('POST', "/companies/$cid/bank-transactions/match", $token, [])['status']);
Assert::count(3, $http->rest('GET', "/companies/$cid/bank-statements", $token)['json']);
Assert::same(403, $http->rest('GET', "/companies/$cid/bank-transactions", $oauth->clientCredentialsToken($ctx, ['invoices:read']))['status']);
Assert::same(404, $http->rest('GET', "/companies/$cid/bank-transactions/999999", $token)['status']);
$openapi = $http->rest('GET', '/openapi.json', null)['json'];
Assert::true(isset($openapi['paths']['/api/v1/companies/{companyId}/bank-statements']['post']));
Assert::true(isset($openapi['components']['schemas']['BankTransactionDetailDto']));

$init = $http->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
	'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1'],
]], $token);
$session = $init['headers']['mcp-session-id'] ?? null;
$http->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $session);
$tools = array_column($http->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $token, $session)['json']['result']['tools'], null, 'name');
foreach (['import_bank_statement', 'list_bank_statements', 'list_bank_transactions', 'get_bank_transaction', 'update_bank_transaction',
	'assign_bank_transaction', 'unassign_bank_transaction', 'match_bank_transactions'] as $tool) {
	Assert::true(isset($tools[$tool]), $tool);
}
Assert::same(['abo'], $tools['import_bank_statement']['inputSchema']['properties']['format']['enum']);
$call = $http->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'list_bank_transactions',
	'arguments' => ['companyId' => $cid, 'direction' => 'out']]], $token, $session)['json']['result'];
Assert::same(['5002'], array_column($call['structuredContent']['items'], 'externalId'));
