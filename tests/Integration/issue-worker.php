<?php

// pomocný proces ConcurrencyTest: vystaví zadaný koncept a vypíše číslo

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

[, $accountId, $userId, $companyId, $documentId, $startAt] = $argv;
$container = App\Tests\Toolkit\TestContainer::create();
$ctx = new App\Application\Shared\TenantContext((int) $accountId, (int) $userId, (int) $companyId, App\Model\Audit\AuditChannel::Web);
while (microtime(true) < (float) $startAt) {
	usleep(1000);
}
echo $container->getByType(App\Application\Invoice\IssueInvoiceHandler::class)->handle($ctx, (int) $documentId)->number;
