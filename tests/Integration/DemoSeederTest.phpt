<?php

/**
 * app:seed: demo účet s historií faktur a plateb za N měsíců (posun hodin, deterministická data),
 * --reset smaže demo účet včetně vystavených dokladů a PDF a založí ho znovu se stejnými daty.
 */

declare(strict_types=1);

use App\Infrastructure\Console\SeedCommand;
use App\Infrastructure\Console\VerifyIntegrityCommand;
use App\Infrastructure\Fixture\DemoSeeder;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$db = $s->get(Connection::class);
$now = $s->clock()->now();
$storageDir = dirname(__DIR__) . '/temp/' . ((int) getenv(Tester\Environment::VariableThread)) . '/storage'; // TestContainer

$summary = fn(): array => $db->fetchAllAssociative(
	"SELECT d.number, d.issue_date, d.issued_at, d.status, d.payment_status, d.total_amount, d.content_hash, c.account_id,
		(SELECT GROUP_CONCAT(CONCAT(p.paid_on, '=', p.amount_amount) ORDER BY p.id) FROM payment p WHERE p.document_id = d.id) AS payments
	FROM document d JOIN company c ON c.id = d.company_id JOIN account_user au ON au.account_id = c.account_id
	JOIN user u ON u.id = au.user_id WHERE u.email = ? AND d.direction = 'issued' ORDER BY d.id",
	[DemoSeeder::Email],
);

$command = new CommandTester($s->get(SeedCommand::class));
Assert::same(2, $command->execute(['--months' => '-1']));
Assert::same(0, $command->execute(['--reset' => true, '--months' => '20']));
Assert::contains('za 20 měsíců', $command->getDisplay());
Assert::equal($now, $s->clock()->now()); // hodiny se po seedu vrátí

$first = $summary();
$accountId = (int) $first[0]['account_id'];
$issued = array_values(array_filter($first, fn(array $d): bool => $d['status'] === 'issued'));
Assert::true(count($issued) >= 40);
Assert::same('2024-07', substr(min(array_column($issued, 'issue_date')), 0, 7)); // 1. 3. 2026 − 20 měsíců
Assert::true(max(array_column($issued, 'issue_date')) <= '2026-03-01');
foreach ($issued as $document) {
	Assert::same($document['issue_date'], substr($document['issued_at'], 0, 10)); // vystaveno „tehdy“
}
$statuses = array_count_values(array_column($first, 'payment_status'));
Assert::true(($statuses['paid'] ?? 0) >= 30);
Assert::same(1, count(array_filter($first, fn(array $d): bool => $d['status'] === 'cancelled')));
Assert::same(1, count(array_filter($first, fn(array $d): bool => $d['status'] === 'draft')));
Assert::true(is_dir($storageDir . '/' . $accountId)); // PDF vystavených faktur
// výzvy k úhradě: uhrazená (vyřízená fakturou) a otevřená; šablona měsíčního předplatného
$proformas = $db->fetchAllAssociative("SELECT d.settled_at, d.related_document_id FROM document d JOIN company c ON c.id = d.company_id WHERE c.account_id = ? AND d.type = 'proforma' AND d.status = 'issued' ORDER BY d.id", [$accountId]);
Assert::same([true, false], array_map(static fn($p) => $p['settled_at'] !== null && $p['related_document_id'] !== null, $proformas));
Assert::same(1, (int) $db->fetchOne('SELECT COUNT(*) FROM recurring_document r JOIN company c ON c.id = r.company_id WHERE c.account_id = ?', [$accountId]));
// výdaje: zaevidované přijaté doklady s úhradami, jeden ke schválení se scanem, pohyby zařazené pravidly, dva k zařazení
$received = $db->fetchAllKeyValue("SELECT CONCAT(d.status, '/', d.payment_status), COUNT(*) FROM document d JOIN company c ON c.id = d.company_id
	WHERE c.account_id = ? AND d.direction = 'received' GROUP BY 1", [$accountId]);
Assert::true(($received['issued/paid'] ?? 0) >= 40);
Assert::same(1, (int) ($received['draft/unpaid'] ?? 0));
Assert::same(1, (int) $db->fetchOne("SELECT COUNT(*) FROM document_attachment a JOIN document d ON d.id = a.document_id JOIN company c ON c.id = d.company_id WHERE c.account_id = ?", [$accountId]));
$transactions = $db->fetchAllKeyValue('SELECT t.match_status, COUNT(*) FROM bank_transaction t JOIN bank_account b ON b.id = t.bank_account_id JOIN company c ON c.id = b.company_id
	WHERE c.account_id = ? GROUP BY 1', [$accountId]);
Assert::same([80, 2], [(int) ($transactions['categorized'] ?? 0), (int) ($transactions['unmatched'] ?? 0)]);

$verify = new CommandTester($s->get(VerifyIntegrityCommand::class));
$verify->execute([]);
Assert::contains('nesouhlasí: 0', $verify->getDisplay());

// bez --reset nic, s --reset znovu a stejně
Assert::same(0, $command->execute([]));
Assert::contains('už existuje', $command->getDisplay());
Assert::same(0, $command->execute(['--reset' => true, '--months' => '20']));
Assert::contains('Smazán demo účet', $command->getDisplay());
$second = $summary();
Assert::notSame($accountId, (int) $second[0]['account_id']);
$strip = fn(array $rows): array => array_map(fn(array $d): array => array_diff_key($d, ['account_id' => 1, 'content_hash' => 1]), $rows);
Assert::same($strip($first), $strip($second));
foreach (['account', 'company', 'stored_file', 'audit_log'] as $table) {
	Assert::same(0, (int) $db->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $table === 'account' ? 'id' : 'account_id'), [$accountId]));
}
Assert::false(is_dir($storageDir . '/' . $accountId));
Assert::same(1, (int) $db->fetchOne('SELECT COUNT(*) FROM user WHERE email = ?', [DemoSeeder::Email]));

// bez historie (E2E): jen účet a kontakty
Assert::same(0, $command->execute(['--reset' => true, '--months' => '0']));
Assert::same([], $summary());
