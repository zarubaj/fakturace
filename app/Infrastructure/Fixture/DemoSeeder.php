<?php

declare(strict_types=1);

namespace App\Infrastructure\Fixture;

use App\Application\Account\RegisterAccountHandler;
use App\Application\Bank\PaymentRulesHandler;
use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Expense\DocumentAttachmentsHandler;
use App\Application\Expense\RecordReceivedPaymentHandler;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\CreateInvoiceDraftHandler;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Recurring\SaveRecurringDocumentHandler;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Mail\UpdateMailSettingsHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Shared\TenantContext;
use App\Infrastructure\TravellingClock;
use App\Model\Account\AccountRepository;
use App\Model\Audit\AuditChannel;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\TransactionSource;
use App\Model\Shared\Money as MoneyEmbeddable;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Utils\FileSystem;
use Random\Engine\Mt19937;
use Random\Randomizer;


/**
 * Ukázková data (make seed, E2E): účet demo@example.invalid / demo-heslo-123, firma s bankovním účtem, SMTP na
 * Mailpit a tři kontakty. Zakládá se přes aplikační služby – stejná pravidla jako v aplikaci.
 *
 * S historií (app:seed --months=N) navíc vystavené faktury za N měsíců zpět včetně plateb, jednoho storna
 * a konceptu, přijaté doklady (hosting, telefon, software, účtenky) s úhradami, pohyby bez dokladu (pojistné OSVČ,
 * osobní výběry, poplatky) zařazené pravidly plateb, pár pohybů k zařazení a přijatý doklad ke schválení se scanem. Hodiny se při tom posouvají na čas každé události (TravellingClock), takže vystavení,
 * platby, created_at i audit nesou datum „tehdy“. Data jsou deterministická (pevné semínko).
 * delete() demo účet smaže celý včetně vystavených dokladů a PDF – jen pro demo účet, nikdy jinde.
 */
final class DemoSeeder
{
	public const string Email = 'demo@example.invalid';
	public const string Password = 'demo-heslo-123';

	/** druhý demo účet s historií pro screenshoty nápovědy (jen E2E DB – tests/e2e/reset-db.php) */
	public const string HistoryEmail = 'demo-historie@example.invalid';

	private const int RandomSeed = 20260301;

	/** @var list<array{\DateTimeImmutable, \Closure(): void}> události historie, provedou se seřazené podle času */
	private array $events = [];

	private Randomizer $random;

	private TenantContext $ctx;

	private int $bankAccountId;

	private \DateTimeImmutable $today;

	private string $email = self::Email;


	public function __construct(
		private readonly string $storageDir,
		private readonly RegisterAccountHandler $register,
		private readonly SaveBankAccountHandler $bankAccounts,
		private readonly SaveContactHandler $contacts,
		private readonly CreateInvoiceDraftHandler $createDraft,
		private readonly IssueInvoiceHandler $issue,
		private readonly RecordPaymentHandler $payments,
		private readonly CancelInvoiceHandler $cancel,
		private readonly MarkInvoiceSentHandler $markSent,
		private readonly UpdateMailSettingsHandler $mailSettings,
		private readonly AccountRepository $accounts,
		private readonly TravellingClock $clock,
		private readonly Connection $connection,
		private readonly EntityManagerInterface $em,
		private readonly SaveReceivedDocumentHandler $received,
		private readonly RecordReceivedPaymentHandler $receivedPayments,
		private readonly DocumentAttachmentsHandler $attachments,
		private readonly PaymentRulesHandler $rules,
		private readonly ListCategoriesQuery $categories,
		private readonly ListPaymentMethodsQuery $paymentMethods,
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $bankTransactions,
		private readonly SaveRecurringDocumentHandler $recurring,
		private readonly \App\Application\Company\CreateCompanyHandler $createCompany,
		private readonly \App\Application\Vat\SaveVatRegistrationHandler $vatRegistration,
	) {
	}


	/**
	 * @param int $historyMonths kolik měsíců zpět (od dneška) vygenerovat faktury a platby; 0 = bez dokladů
	 * @param string $email e-mail demo účtu (Email, nebo HistoryEmail pro screenshoty)
	 * @return bool false = demo účet už existuje
	 */
	public function seed(int $historyMonths = 0, string $email = self::Email): bool
	{
		$this->email = $email;
		if ($historyMonths < 0) {
			throw new \InvalidArgumentException('Počet měsíců historie nesmí být záporný.');
		}
		if ($this->accounts->findUserByEmail($email) !== null) {
			return false;
		}
		$today = $this->clock->today();
		$start = $today->modify('first day of this month')->modify("-$historyMonths months");
		try {
			// účet „vznikl“ pár dní před první fakturou
			if ($historyMonths > 0) {
				$this->clock->travelTo($start->modify('-5 days')->setTime(8, 30));
			}
			[$ctx, $bankAccountId, $contactIds] = $this->createAccount();
			if ($historyMonths > 0) {
				$this->createHistory($ctx, $bankAccountId, $contactIds, $start, $today);
				$this->createVatCompany($ctx, $contactIds, $today);
			}
		} finally {
			$this->clock->travelTo(null);
		}
		return true;
	}


	/**
	 * Smaže demo účet se vším (doklady, platby, PDF, audit, OAuth). Vystavené doklady jsou neměnné –
	 * maže se přímo v DB mimo doménu (kaskády FK triggery položek nespouští), proto jen pro demo účet.
	 * @return bool false = demo účet neexistuje
	 * @throws \RuntimeException demo uživatel je členem účtu s dalšími uživateli
	 */
	public function delete(): bool
	{
		$userId = $this->connection->fetchOne('SELECT id FROM user WHERE email = ?', [self::Email]);
		if ($userId === false) {
			return false;
		}
		$userId = (int) $userId;
		/** @var list<int> $accountIds */
		$accountIds = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT account_id FROM account_user WHERE user_id = ?', [$userId]));
		$shared = $accountIds === [] ? 0 : (int) $this->connection->fetchOne(
			'SELECT COUNT(*) FROM account_user WHERE account_id IN (?) AND user_id <> ?',
			[$accountIds, $userId],
			[ArrayParameterType::INTEGER],
		);
		if ($shared > 0) {
			throw new \RuntimeException('Demo účet má další uživatele – mazání odmítnuto.');
		}

		$this->connection->transactional(function (Connection $db) use ($accountIds, $userId): void {
			if ($accountIds !== []) {
				$in = [$accountIds];
				$types = [ArrayParameterType::INTEGER];
				$companies = 'SELECT id FROM company WHERE account_id IN (?)';
				// doklady před firmou: FK dokladu na řadu / způsob úhrady / účet je RESTRICT
				$db->executeStatement("DELETE FROM payment WHERE company_id IN ($companies)", $in, $types);
				$db->executeStatement("DELETE FROM document WHERE company_id IN ($companies)", $in, $types);
				// šablony pravidelných dokladů před kontakty (FK kontaktu šablony je RESTRICT)
				$db->executeStatement("DELETE FROM recurring_document WHERE company_id IN ($companies)", $in, $types);
				// pravidla před kategoriemi (FK kategorie pravidla je RESTRICT)
				$db->executeStatement("DELETE FROM payment_rule WHERE company_id IN ($companies)", $in, $types);
				$db->executeStatement('DELETE r FROM oauth_refresh_token r JOIN oauth_access_token a ON a.identifier = r.access_token_identifier WHERE a.account_id IN (?)', $in, $types);
				foreach (['oauth_access_token', 'oauth_consent', 'oauth_client', 'oauth_client_source', 'idempotency_key', 'stored_file', 'audit_log'] as $table) {
					$db->executeStatement("DELETE FROM $table WHERE account_id IN (?)", $in, $types);
				}
				// kaskádou firma (účty, řady, číselníky, kontakty, importy, daně) a členství
				$db->executeStatement('DELETE FROM account WHERE id IN (?)', $in, $types);
			}
			$db->executeStatement('DELETE FROM audit_log WHERE user_id = ?', [$userId]);
			$db->executeStatement('DELETE FROM user WHERE id = ?', [$userId]);
		});
		$this->em->clear();
		foreach ($accountIds as $accountId) {
			FileSystem::delete($this->storageDir . '/' . $accountId);
		}
		return true;
	}


	/** @return array{TenantContext, int, array{acme: int, bakery: int, svoboda: int}} */
	private function createAccount(): array
	{
		$ids = $this->register->handle([
			'name' => 'Jana Nováková',
			'email' => $this->email,
			'password' => self::Password,
			'company' => [
				'name' => 'Jana Nováková',
				'ico' => '12345678',
				'street' => 'Vinohradská 12',
				'city' => 'Praha 2',
				'zip' => '120 00',
				'email' => 'jana@example.invalid',
				'phone' => '+420 777 123 456',
				'registryText' => 'Fyzická osoba zapsaná v živnostenském rejstříku vedeném Úřadem městské části Praha 2',
			],
		], AuditChannel::Cli);
		$ctx = new TenantContext($ids['accountId'], $ids['userId'], $ids['companyId'], AuditChannel::Cli);
		$bankAccount = $this->bankAccounts->handle($ctx, null, [
			'name' => 'mBank', 'accountNumber' => '670100-2212345678', 'bankCode' => '6210', 'isDefault' => true, 'pairingEnabled' => true,
		]);
		// odesílání e-mailů přes sdílený Mailpit (vývoj a E2E): http://mailpit:8025
		$this->mailSettings->handle($ctx, [
			'smtpHost' => 'mailpit', 'smtpPort' => 1025, 'smtpEncryption' => 'none',
			'fromEmail' => 'jana@example.invalid', 'fromName' => 'Jana Nováková',
		]);
		$contactIds = [];
		foreach ([
			'acme' => ['name' => 'ACME s.r.o.', 'ico' => '27082440', 'dic' => 'CZ27082440', 'street' => 'Na Příkopě 1', 'city' => 'Praha 1', 'zip' => '110 00', 'email' => 'fakturace@acme.example'],
			'bakery' => ['name' => 'Pekárna U Lípy', 'ico' => '87654321', 'street' => 'Masarykova 5', 'city' => 'Brno', 'zip' => '602 00'],
			'svoboda' => ['name' => 'Petr Svoboda', 'street' => 'Lidická 44', 'city' => 'Olomouc', 'zip' => '779 00', 'defaultDueDays' => 30],
		] as $key => $contact) {
			$contactIds[$key] = $this->contacts->handle($ctx, null, $contact)->id;
		}
		return [$ctx, $bankAccount->id, $contactIds];
	}


	/**
	 * Měsíčně: ACME (hodiny vývoje + správa serveru, ke konci měsíce), Pekárna U Lípy (správa e-shopu,
	 * na začátku měsíce), občas Petr Svoboda (konzultace) a jednorázový odběratel bez kontaktu.
	 * Platby většinou kolem splatnosti, občas pozdě nebo nadvakrát; neuhrazené jen poslední měsíce.
	 * @param array{acme: int, bakery: int, svoboda: int} $contactIds
	 */
	private function createHistory(TenantContext $ctx, int $bankAccountId, array $contactIds, \DateTimeImmutable $start, \DateTimeImmutable $today): void
	{
		$this->random = new Randomizer(new Mt19937(self::RandomSeed));
		$this->events = [];
		$this->ctx = $ctx;
		$this->bankAccountId = $bankAccountId;
		$this->today = $today;
		$once = [
			['name' => 'Kavárna Na Rohu', 'street' => 'Palackého 8', 'city' => 'Plzeň', 'zip' => '301 00', 'email' => 'info@kavarna.example'],
			['name' => 'Spolek přátel Šumavy, z. s.', 'ico' => '22667788', 'street' => 'Náměstí 3', 'city' => 'Vimperk', 'zip' => '385 01'],
			['name' => 'Martin Dvořák', 'street' => 'Husova 17', 'city' => 'Liberec', 'zip' => '460 01'],
		];
		for ($month = $start, $i = 0; $month <= $today; $month = $month->modify('+1 month'), $i++) {
			$lastDay = (int) $month->format('t');
			// ACME – vývoj a správa serveru, ke konci měsíce
			$hours = $this->random->getInt(12, 40);
			$this->addInvoice($month->setDate((int) $month->format('Y'), (int) $month->format('n'), $this->random->getInt($lastDay - 4, $lastDay)), 14, ['contactId' => $contactIds['acme']], [
				['name' => 'Vývoj webové aplikace – ' . self::monthName($month), 'quantity' => (string) $hours, 'unit' => 'h', 'unitPrice' => '1200.00'],
				['name' => 'Správa serveru', 'quantity' => '1', 'unit' => 'měs.', 'unitPrice' => '2500.00'],
			]);
			// Pekárna – paušál na začátku měsíce, občas úpravy navíc
			$items = [['name' => 'Správa e-shopu – ' . self::monthName($month), 'quantity' => '1', 'unit' => 'měs.', 'unitPrice' => '3500.00']];
			if ($this->random->getInt(1, 3) === 1) {
				$items[] = ['name' => 'Úprava šablon e-shopu', 'quantity' => (string) $this->random->getInt(2, 8), 'unit' => 'h', 'unitPrice' => '900.00'];
			}
			$this->addInvoice($month->modify('+' . $this->random->getInt(1, 5) . ' days'), 14, ['contactId' => $contactIds['bakery']], $items);
			// Petr Svoboda – občasné konzultace (splatnost 30 dní z kontaktu)
			if ($this->random->getInt(1, 3) === 1) {
				$this->addInvoice($month->modify('+' . $this->random->getInt(8, 20) . ' days'), 30, ['contactId' => $contactIds['svoboda']], [
					['name' => 'Konzultace – správa domácí sítě', 'quantity' => (string) $this->random->getInt(1, 4), 'unit' => 'h', 'unitPrice' => '800.00'],
				]);
			}
			// jednorázový odběratel bez kontaktu (inline)
			if ($i % 5 === 2) {
				$this->addInvoice($month->modify('+' . $this->random->getInt(10, 18) . ' days'), 14, ['customer' => $once[intdiv($i, 5) % count($once)]], [
					['name' => 'Tvorba webové prezentace', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => (string) ($this->random->getInt(8, 18) * 1000) . '.00'],
				]);
			}
			// jedno storno: faktura s chybnou částkou, stornovaná druhý den
			if ($i === 3) {
				$this->addCancelled($month->modify('+11 days'), $contactIds['acme']);
			}
		}

		$this->createExpenses($start, $today);

		$events = $this->events;
		$this->events = [];
		usort($events, fn(array $a, array $b): int => $a[0] <=> $b[0]);
		foreach ($events as [$at, $run]) {
			$this->clock->travelTo($at);
			$run();
		}

		// pravidla plateb zařadí pohyby bez dokladu; pár pohybů zůstane k zařazení
		$this->clock->travelTo($today->setTime(8, 0));
		$this->rules->apply($ctx);

		// přijatý doklad ke schválení: jen scan a vytěžené údaje (jako od AI asistenta přes MCP)
		$this->clock->travelTo($today->setTime(8, 10));
		$draft = $this->received->handle($ctx, null, [
			'supplier' => ['name' => 'Kancelářské potřeby Pavel Malý', 'ico' => '11225566', 'city' => 'Praha'],
			'supplierNumber' => '2026-0815', 'issueDate' => $today->format('Y-m-d'),
			'items' => [['name' => 'Papír, toner', 'unitPrice' => '1290.00', 'vatRate' => '21']],
		]);
		$this->attachments->addContent($ctx, $draft->id, 'faktura-papirnictvi.pdf', self::demoPdf());

		// výzvy k úhradě: uhrazená (automaticky vznikla faktura) a čekající na platbu; šablona měsíčního předplatného
		$this->clock->travelTo($today->modify('-6 days')->setTime(9, 0));
		$hosting = [['name' => 'Hosting a správa webu – ' . self::monthName($today), 'quantity' => '1', 'unit' => 'měs.', 'unitPrice' => '990.00']];
		$paid = $this->createDraft->handle($ctx, ['contactId' => $contactIds['svoboda'], 'items' => $hosting], IssuedDocumentKind::PaymentRequest);
		$paid = $this->issue->handle($ctx, $paid->id, null, IssuedDocumentKind::PaymentRequest);
		$open = $this->createDraft->handle($ctx, ['contactId' => $contactIds['bakery'], 'items' => [['name' => 'Roční licence pokladního systému', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '6000.00']]], IssuedDocumentKind::PaymentRequest);
		$this->issue->handle($ctx, $open->id, null, IssuedDocumentKind::PaymentRequest);
		$this->clock->travelTo($today->modify('-2 days')->setTime(10, 0));
		$this->payments->handle($ctx, $paid->id, ['amount' => '990.00', 'bankAccountId' => $this->bankAccountId], IssuedDocumentKind::PaymentRequest);
		$this->clock->travelTo($today->setTime(8, 12));
		$this->recurring->handle($ctx, null, [
			'name' => 'Hosting – Petr Svoboda', 'contactId' => $contactIds['svoboda'], 'outputType' => 'proforma',
			'startsOn' => $today->modify('first day of next month')->format('Y-m-d'), 'issueOffsetDays' => 5,
			'items' => [['name' => 'Hosting a správa webu – {mesic} {rok}', 'quantity' => '1', 'unit' => 'měs.', 'unitPrice' => '990.00']],
		]);

		// rozpracovaný koncept na dnešek
		$this->clock->travelTo($today->setTime(8, 15));
		$this->createDraft->handle($ctx, [
			'contactId' => $contactIds['acme'],
			'items' => [['name' => 'Vývoj webové aplikace – ' . self::monthName($today), 'quantity' => '6', 'unit' => 'h', 'unitPrice' => '1200.00']],
		]);
	}


	/**
	 * Vystavení faktury a podle náhody její úhrada (události se provedou později v časovém pořadí).
	 * @param array<string, mixed> $party contactId nebo customer
	 * @param list<array<string, string>> $items
	 */
	private function addInvoice(\DateTimeImmutable $issueDate, int $dueDays, array $party, array $items): void
	{
		if ($issueDate > $this->today) {
			return;
		}
		$dueDate = $issueDate->modify("+$dueDays days");
		$invoice = new DemoInvoiceRef;
		$this->events[] = [$issueDate->setTime(9, $this->random->getInt(0, 59)), function () use ($invoice, $issueDate, $dueDate, $party, $items): void {
			$draft = $this->createDraft->handle($this->ctx, $party + [
				'issueDate' => $issueDate->format('Y-m-d'),
				'dueDate' => $dueDate->format('Y-m-d'),
				'items' => $items,
			]);
			$issued = $this->issue->handle($this->ctx, $draft->id);
			$invoice->id = $issued->id;
			$invoice->total = Money::of($issued->total, $issued->currency);
			// starší faktury jsou odeslané (zamčené); poslední dva týdny zůstávají neodeslané k předvedení
			if ($issueDate < $this->today->modify('-14 days')) {
				$this->markSent->handle($this->ctx, $issued->id, ['note' => 'ukázková data']);
			}
		}];

		$roll = $this->random->getInt(1, 100);
		if ($roll <= 12 && $dueDate > $this->today->modify('-75 days')) {
			return; // neuhrazená (ještě ve splatnosti nebo po ní) – jen v posledních měsících
		}
		if ($roll > 12 && $roll <= 22) {
			// nadvakrát: polovina kolem splatnosti, zbytek pozdě
			$this->addPayment($invoice, $issueDate, $dueDate->modify('-' . $this->random->getInt(0, 4) . ' days'), 50);
			$this->addPayment($invoice, $issueDate, $dueDate->modify('+' . $this->random->getInt(10, 30) . ' days'));
		} elseif ($roll > 22 && $roll <= 34) {
			$this->addPayment($invoice, $issueDate, $dueDate->modify('+' . $this->random->getInt(5, 25) . ' days'));
		} else {
			$this->addPayment($invoice, $issueDate, $dueDate->modify(sprintf('%+d days', $this->random->getInt(-6, 2))));
		}
	}


	/** @param int|null $percent část celkové částky; null = celý zbytek */
	private function addPayment(DemoInvoiceRef $invoice, \DateTimeImmutable $issueDate, \DateTimeImmutable $paidOn, ?int $percent = null): void
	{
		$paidOn = max($paidOn, $issueDate->modify('+1 day'));
		if ($paidOn > $this->today) {
			return;
		}
		$this->events[] = [$paidOn->setTime(10, $this->random->getInt(0, 59)), function () use ($invoice, $paidOn, $percent): void {
			$amount = $percent === null
				? $invoice->total->minus($invoice->paid ?? $invoice->total->multipliedBy(0))
				: $invoice->total->multipliedBy($percent)->dividedBy(100, RoundingMode::Down);
			$this->payments->handle($this->ctx, $invoice->id, [
				'paidOn' => $paidOn->format('Y-m-d'),
				'amount' => (string) $amount->getAmount(),
				'bankAccountId' => $this->bankAccountId,
			]);
			$invoice->paid = $invoice->paid === null ? $amount : $invoice->paid->plus($amount);
		}];
	}


	private function addCancelled(\DateTimeImmutable $issueDate, int $contactId): void
	{
		$invoice = new DemoInvoiceRef;
		$this->events[] = [$issueDate->setTime(14, 5), function () use ($invoice, $issueDate, $contactId): void {
			$draft = $this->createDraft->handle($this->ctx, [
				'contactId' => $contactId,
				'issueDate' => $issueDate->format('Y-m-d'),
				'items' => [['name' => 'Vývoj webové aplikace – mimořádné práce', 'quantity' => '120', 'unit' => 'h', 'unitPrice' => '1200.00']],
			]);
			$invoice->id = $this->issue->handle($this->ctx, $draft->id)->id;
		}];
		$this->events[] = [$issueDate->modify('+1 day')->setTime(9, 40), function () use ($invoice): void {
			$this->cancel->handle($this->ctx, $invoice->id, 'Chybně uvedený počet hodin, nahrazeno novou fakturou.');
		}];
	}


	/**
	 * Výdaje: dodavatelé s účty, pravidla plateb, měsíčně hosting a telefon (faktury s DPH, úhrada převodem),
	 * obden tankování hotově (účtenka); pohyby bez dokladu – zálohy na sociální a zdravotní pojištění, osobní výběry,
	 * poplatek bance a na konci dvě neznámé platby k zařazení.
	 */
	/**
	 * Druhá firma účtu – plátce DPH (s.r.o., čtvrtletní období) od začátku předminulého měsíce: faktury s DPH
	 * (tuzemsko 21 % a 12 %, služba do EU), přijatý doklad s odpočtem. Ukázka pro Přehled DPH a nápovědu.
	 * @param array{acme: int, bakery: int, svoboda: int} $contactIds
	 */
	private function createVatCompany(TenantContext $ctx, array $contactIds, \DateTimeImmutable $today): void
	{
		$company = $this->createCompany->handle($ctx, [
			'name' => 'Nováková Design s.r.o.', 'legalForm' => 'legal_entity', 'ico' => '12345679',
			'street' => 'Vinohradská 12', 'city' => 'Praha 2', 'zip' => '120 00', 'email' => 'design@example.invalid',
			'registryText' => 'Zapsáno v obchodním rejstříku vedeném Městským soudem v Praze, oddíl C, vložka 12345.',
		]);
		$vat = $ctx->withCompany($company->id);
		$start = $today->modify('first day of this month')->modify('-2 months');
		$this->clock->travelTo($start->setTime(8, 0));
		$this->bankAccounts->handle($vat, null, ['name' => 'Fio', 'accountNumber' => '2000145399', 'bankCode' => '0800', 'isDefault' => true]);
		$this->vatRegistration->handle($vat, null, ['status' => 'payer', 'validFrom' => $start->format('Y-m-d'), 'dic' => 'CZ12345679', 'taxPeriod' => 'quarter',
			'note' => 'Dobrovolná registrace']);
		$invoices = [
			[$start->modify('+9 days'), ['contactId' => $contactIds['acme'], 'items' => [['name' => 'Grafický návrh webu', 'quantity' => '1', 'unitPrice' => '24000']]], true],
			[$start->modify('+1 month +4 days'), ['contactId' => $contactIds['bakery'], 'items' => [
				['name' => 'Logo a vizuální styl', 'quantity' => '1', 'unitPrice' => '15000'],
				['name' => 'Tištěný katalog', 'quantity' => '50', 'unitPrice' => '120', 'vatRate' => '12'],
			]], true],
			[$start->modify('+1 month +12 days'), ['customer' => ['name' => 'Kunde GmbH', 'street' => 'Hauptstraße 1', 'city' => 'Berlin', 'zip' => '10115', 'country' => 'DE', 'dic' => 'DE123456789'],
				'items' => [['name' => 'UX konzultace (EN)', 'quantity' => '8', 'unit' => 'h', 'unitPrice' => '1500']]], false],
		];
		foreach ($invoices as [$date, $input, $paid]) {
			if ($date > $today) {
				continue;
			}
			$this->clock->travelTo($date->setTime(9, 15));
			$draft = $this->createDraft->handle($vat, $input + ['issueDate' => $date->format('Y-m-d')]);
			$invoice = $this->issue->handle($vat, $draft->id);
			if ($paid && $date->modify('+10 days') <= $today) {
				$this->clock->travelTo($date->modify('+10 days')->setTime(10, 0));
				$this->payments->handle($vat, $invoice->id, ['amount' => $invoice->total, 'paidOn' => $date->modify('+10 days')->format('Y-m-d')]);
			}
		}
		$received = $start->modify('+15 days');
		$this->clock->travelTo($received->setTime(11, 0));
		$doc = $this->received->handle($vat, null, [
			'supplier' => ['name' => 'Adobe Systems Software Ireland Ltd', 'country' => 'IE'], 'supplierNumber' => 'IE-' . $received->format('ym') . '01',
			'issueDate' => $received->format('Y-m-d'), 'taxableSupplyDate' => $received->format('Y-m-d'), 'receivedAt' => $received->format('Y-m-d'),
			'reverseCharge' => true, 'record' => true, 'items' => [['name' => 'Creative Cloud (samovyměření)', 'quantity' => '1', 'unitPrice' => '1500', 'vatRate' => '21']],
		]);
		$this->receivedPayments->handle($vat, $doc->id, ['amount' => $doc->total, 'paidOn' => $received->format('Y-m-d')]);
	}


	private function createExpenses(\DateTimeImmutable $start, \DateTimeImmutable $today): void
	{
		$ctx = $this->ctx;
		$cat = [];
		foreach ($this->categories->handle($ctx) as $c) {
			$cat[(string) $c->code] = $c->id;
		}
		$method = [];
		foreach ($this->paymentMethods->handle($ctx) as $m) {
			$method[$m->code] ??= $m->id;
		}
		$suppliers = [];
		foreach ([
			'hosting' => ['name' => 'Cloudík s.r.o.', 'ico' => '24681357', 'dic' => 'CZ24681357', 'street' => 'Serverová 1', 'city' => 'Brno', 'zip' => '602 00',
				'bankAccounts' => [['accountNumber' => '2400111222', 'bankCode' => '2010']]],
			'phone' => ['name' => 'Telefonica Demo a.s.', 'ico' => '13572468', 'city' => 'Praha', 'zip' => '140 00',
				'bankAccounts' => [['accountNumber' => '19-1234567890', 'bankCode' => '0800']]],
		] as $key => $contact) {
			$suppliers[$key] = $this->contacts->handle($ctx, null, $contact)->id;
		}
		$this->rules->save($ctx, null, ['name' => 'Sociální pojištění (OSSZ)', 'categoryId' => $cat['insurance_social'], 'direction' => 'out', 'counterpartyAccount' => '27-*', 'counterpartyBankCode' => '0710', 'priority' => 10]);
		$this->rules->save($ctx, null, ['name' => 'Zdravotní pojištění (VZP)', 'categoryId' => $cat['insurance_health'], 'direction' => 'out', 'counterpartyAccount' => '1011-*', 'counterpartyBankCode' => '0710', 'priority' => 20]);
		$this->rules->save($ctx, null, ['name' => 'Výběr z bankomatu', 'categoryId' => $cat['personal_withdrawal'], 'direction' => 'out', 'messageContains' => 'bankomat', 'priority' => 30]);
		$this->rules->save($ctx, null, ['name' => 'Poplatek za vedení účtu', 'categoryId' => $cat['bank_fees'], 'direction' => 'out', 'messageContains' => 'poplatek', 'amountTo' => '200', 'priority' => 40]);

		for ($month = $start, $i = 0; $month <= $today; $month = $month->modify('+1 month'), $i++) {
			$d = static fn(int $day): \DateTimeImmutable => $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min($day, (int) $month->format('t')));
			// hosting: faktura s DPH, úhrada převodem kolem splatnosti
			$this->addReceived($d(3), [
				'contactId' => $suppliers['hosting'], 'supplierNumber' => sprintf('CL%s%04d', $month->format('y'), 300 + $i), 'variableSymbol' => sprintf('%s%04d', $month->format('ym'), 300 + $i),
				'categoryId' => $cat['software'], 'paymentMethodId' => $method['transfer'] ?? null,
				'items' => [['name' => 'Virtuální server VPS M – ' . self::monthName($month), 'unitPrice' => '690.00', 'vatRate' => '21'],
					['name' => 'Zálohování', 'unitPrice' => '99.00', 'vatRate' => '21']],
			], $d(12));
			// telefon a internet: faktura, provozní režie
			$this->addReceived($d(6), [
				'contactId' => $suppliers['phone'], 'supplierNumber' => sprintf('TD%s%05d', $month->format('ym'), 1000 + $i), 'variableSymbol' => sprintf('77%s%04d', $month->format('ym'), $i),
				'categoryId' => $cat['overhead'], 'pricesIncludeVat' => true, 'paymentMethodId' => $method['transfer'] ?? null,
				'items' => [['name' => 'Mobilní tarif a internet – ' . self::monthName($month), 'unitPrice' => '849.00', 'vatRate' => '21']],
			], $d(20));
			// tankování na služební cestu – účtenka hotově (uhradí se při zaevidování)
			if ($i % 2 === 1) {
				$this->addReceived($d(15), [
					'type' => 'receipt', 'supplier' => ['name' => 'Čerpací stanice Benzina'], 'categoryId' => $cat['travel'], 'pricesIncludeVat' => true,
					'paymentMethodId' => $method['cash'] ?? null,
					'items' => [['name' => 'Nafta', 'quantity' => '1', 'unitPrice' => (string) ($this->random->getInt(900, 1800)) . '.00', 'vatRate' => '21']],
				], null);
			}
			// pohyby bez dokladu
			$this->addTransaction($d(8), '-4759.00', '27-6014780201', '0710', 'Záloha sociální pojištění', '7101234567');
			$this->addTransaction($d(8), '-3143.00', '1011-7925201', '0710', 'Záloha zdravotní pojištění', '7101234567');
			$this->addTransaction($d(18), '-' . ($this->random->getInt(2, 8) * 1000) . '.00', null, null, 'Výběr z bankomatu Praha', null);
			$this->addTransaction($d(28), '-99.00', null, null, 'Poplatek za vedení účtu', null);
		}
		// k zařazení: neznámé platby za poslední měsíc
		$this->addTransaction($today->modify('-6 days'), '1500.00', '2900692638', '2010', 'Vrácení přeplatku', null);
		$this->addTransaction($today->modify('-3 days'), '-2350.00', null, null, 'Platba kartou ALZA.CZ', null);
	}


	/**
	 * přijatý doklad (zaevidovaný) a jeho úhrada
	 * @param array<string, mixed> $input
	 */
	private function addReceived(\DateTimeImmutable $date, array $input, ?\DateTimeImmutable $paidOn): void
	{
		if ($date > $this->today) {
			return;
		}
		$this->events[] = [$date->setTime(11, $this->random->getInt(0, 59)), function () use ($date, $input, $paidOn): void {
			$doc = $this->received->handle($this->ctx, null, $input + [
				'issueDate' => $date->format('Y-m-d'), 'receivedAt' => $date->format('Y-m-d'), 'dueDate' => $date->modify('+14 days')->format('Y-m-d'),
			], record: true);
			if ($paidOn !== null && $paidOn <= $this->today && $doc->paymentStatus !== 'paid') {
				$this->receivedPayments->handle($this->ctx, $doc->id, [
					'paidOn' => $paidOn->format('Y-m-d'), 'amount' => $doc->remainingAmount, 'bankAccountId' => $this->bankAccountId,
				]);
			}
		}];
	}


	/** bankovní pohyb bez dokladu (jako z výpisu) */
	private function addTransaction(\DateTimeImmutable $date, string $amount, ?string $account, ?string $bankCode, string $message, ?string $variableSymbol): void
	{
		if ($date > $this->today) {
			return;
		}
		$this->events[] = [$date->setTime(7, 30), function () use ($date, $amount, $account, $bankCode, $message, $variableSymbol): void {
			$bankAccount = $this->companies->getBankAccount($this->ctx->companyId(), $this->bankAccountId);
			$tx = new BankTransaction($bankAccount, $date, MoneyEmbeddable::of(Money::of($amount, 'CZK')), 'demo-' . $date->format('Ymd') . '-' . bin2hex(random_bytes(4)), TransactionSource::Manual);
			$tx->describe($account, $bankCode, null, $variableSymbol, null, null, $message, [], null);
			$this->bankTransactions->add($tx);
			$this->em->flush();
		}];
	}


	/** jednoduché PDF „scanu“ přijaté faktury pro ukázku přílohy */
	private static function demoPdf(): string
	{
		$text = 'Faktura 2026-0815 - Kancelarske potreby Pavel Maly - celkem 1 560,90 Kc (ukazkova data)';
		$stream = "BT /F1 12 Tf 50 780 Td ($text) Tj ET";
		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
			'<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream",
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		];
		$pdf = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $n => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($n + 1) . " 0 obj\n$object\nendobj\n";
		}
		$xref = strlen($pdf);
		$pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}
		return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
	}


	private static function monthName(\DateTimeImmutable $date): string
	{
		$names = ['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
		return $names[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
	}
}
