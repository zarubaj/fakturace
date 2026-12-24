<?php

/**
 * ARES přes aplikační službu, REST (GET /registry/subjects?ico=) a MCP tool lookup_business_registry: stejný výsledek,
 * neplatné IČO = 422 (kontrolní číslice), neexistující = 404, nedostupný rejstřík = chyba, scope contacts:read.
 */

declare(strict_types=1);

use App\Application\Registry\LookupBusinessRegistryQuery;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\FixtureBusinessRegistry;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$http = new HttpCall($s->container);
$ctx = $s->newTenant();
$query = $s->get(LookupBusinessRegistryQuery::class);

// služba
$subject = $query->handle($ctx, ['ico' => ' 12345679 ']);
Assert::same('Ukázka Rejstříku s.r.o.', $subject->name);
Assert::same('Praha 6', $subject->city);
Assert::exception(fn() => $query->handle($ctx, ['ico' => '12345678']), ValidationFailed::class);
Assert::same('ico_checksum', Assert::exception(fn() => $query->lookup('12345678'), ValidationFailed::class)->errors[0]->code);
Assert::same('ico', Assert::exception(fn() => $query->lookup('123'), ValidationFailed::class)->errors[0]->code);
Assert::exception(fn() => $query->lookup('00006947'), NotFound::class);
Assert::exception(fn() => $query->lookup(FixtureBusinessRegistry::UnavailableIco), DomainError::class, 'registry.unavailable');
$withoutScope = new TenantContext($ctx->accountId, $ctx->userId, null, $ctx->channel, 'klient', ['invoices:read']);
Assert::exception(fn() => $query->handle($withoutScope, ['ico' => '12345679']), Forbidden::class);

// REST
$oauth = new OAuthHelper($s, $http);
$token = $oauth->clientCredentialsToken($ctx);
$rest = $http->rest('GET', '/registry/subjects?ico=12345679', $token);
Assert::same(200, $rest['status'], $rest['body']);
Assert::same($subject->toArray(), $rest['json']);
Assert::same(422, $http->rest('GET', '/registry/subjects?ico=12345678', $token)['status']);
Assert::same(404, $http->rest('GET', '/registry/subjects?ico=00006947', $token)['status']);
$limited = $oauth->clientCredentialsToken($ctx, ['invoices:read']);
Assert::same(403, $http->rest('GET', '/registry/subjects?ico=12345679', $limited)['status']);

// MCP
$init = $http->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
	'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1'],
]], $token);
$session = $init['headers']['mcp-session-id'] ?? null;
$http->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $session);
$tools = array_column($http->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $token, $session)['json']['result']['tools'], null, 'name');
Assert::true($tools['lookup_business_registry']['annotations']['readOnlyHint'] ?? false);
$result = $http->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => [
	'name' => 'lookup_business_registry', 'arguments' => ['ico' => '87654326'],
]], $token, $session)['json']['result'];
Assert::false($result['isError'] ?? false);
Assert::same('Jana Ukázková', $result['structuredContent']['name']);
Assert::same('individual', $result['structuredContent']['legalForm']);
