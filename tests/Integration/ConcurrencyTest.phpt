<?php

/** Dva souběžné procesy vystaví dva koncepty téže řady → dvě různá po sobě jdoucí čísla (zámek čítače). */

declare(strict_types=1);

use Tester\Assert;
use Tester\Environment;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant();
$drafts = [$s->draft($ctx)->id, $s->draft($ctx)->id, $s->draft($ctx)->id, $s->draft($ctx)->id];

$startAt = microtime(true) + 1.5;
$processes = [];
$outputs = [];
foreach ($drafts as $id) {
	$cmd = [PHP_BINARY, __DIR__ . '/issue-worker.php', (string) $ctx->accountId, (string) $ctx->userId, (string) $ctx->companyId(), (string) $id, (string) $startAt];
	$processes[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['FAKTURACE_TEST_RUN' => getenv('FAKTURACE_TEST_RUN') ?: 'manual', Environment::VariableThread => getenv(Environment::VariableThread) ?: '0'] + getenv());
	$outputs[] = $pipes;
}
$numbers = [];
foreach ($processes as $i => $process) {
	$numbers[] = trim((string) stream_get_contents($outputs[$i][1]));
	$errors = stream_get_contents($outputs[$i][2]);
	Assert::same(0, proc_close($process), (string) $errors);
}
sort($numbers);
Assert::same(['2611000001', '2611000002', '2611000003', '2611000004'], $numbers);
