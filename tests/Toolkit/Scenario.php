<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Application\Account\RegisterAccountHandler;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Contact\SaveContactHandler;
use App\Application\Invoice\CreateInvoiceDraftHandler;
use App\Application\Invoice\InvoiceDto;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Shared\TenantContext;
use App\Infrastructure\FixedClock;
use App\Model\Audit\AuditChannel;
use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;
use Nette\DI\Container;


/** Opakované kroky integračních testů: nový účet s firmou a bankovním účtem, kontakt, koncept, vystavení. */
final class Scenario
{
	private static int $counter = 0;


	public function __construct(
		public readonly Container $container,
	) {
	}


	/**
	 * @template T of object
	 * @param class-string<T> $type
	 * @return T
	 */
	public function get(string $type): object
	{
		return $this->container->getByType($type);
	}


	public function clock(): FixedClock
	{
		$clock = $this->get(Clock::class);
		\assert($clock instanceof FixedClock);
		return $clock;
	}


	/** nový účet + uživatel + firma (+ výchozí bankovní účet) → kontext webu */
	public function newTenant(string $name = 'Jan Test', bool $bankAccount = true): TenantContext
	{
		$email = sprintf('t%d-%d-%s@example.invalid', getmypid(), ++self::$counter, bin2hex(random_bytes(3)));
		$ids = $this->get(RegisterAccountHandler::class)->handle([
			'name' => $name,
			'email' => $email,
			'password' => 'heslo-heslo-123',
			'company' => ['name' => $name, 'ico' => '12345678', 'street' => 'Dlouhá 1', 'city' => 'Praha', 'zip' => '11000'],
		]);
		$ctx = new TenantContext($ids['accountId'], $ids['userId'], $ids['companyId'], AuditChannel::Web);
		if ($bankAccount) {
			$this->bankAccount($ctx);
		}
		return $ctx;
	}


	public function bankAccount(TenantContext $ctx): int
	{
		return $this->get(SaveBankAccountHandler::class)->handle($ctx, null, [
			'name' => 'mBank', 'accountNumber' => '670100-2212345678', 'bankCode' => '6210', 'isDefault' => true,
		])->id;
	}


	public function contact(TenantContext $ctx, string $name = 'Odběratel s.r.o.'): int
	{
		return $this->get(SaveContactHandler::class)->handle($ctx, null, ['name' => $name, 'ico' => '87654321', 'city' => 'Brno'])->id;
	}


	/** @param array<string, mixed> $override */
	public function draft(TenantContext $ctx, array $override = []): InvoiceDto
	{
		return $this->get(CreateInvoiceDraftHandler::class)->handle($ctx, $override + [
			'customer' => ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'],
			'issueDate' => $this->clock()->today()->format('Y-m-d'),
			'items' => [
				['name' => 'Vývoj', 'quantity' => '10', 'unit' => 'h', 'unitPrice' => '1000.00'],
			],
		]);
	}


	/** @param array<string, mixed> $override */
	public function issued(TenantContext $ctx, array $override = [], ?string $manualNumber = null): InvoiceDto
	{
		return $this->get(IssueInvoiceHandler::class)->handle($ctx, $this->draft($ctx, $override)->id, $manualNumber);
	}


	/** @param array<string, mixed> $override koncept výzvy k úhradě (stejné vstupy jako faktura, řada VU) */
	public function paymentRequestDraft(TenantContext $ctx, array $override = []): InvoiceDto
	{
		return $this->get(CreateInvoiceDraftHandler::class)->handle($ctx, $override + [
			'customer' => ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'],
			'issueDate' => $this->clock()->today()->format('Y-m-d'),
			'items' => [
				['name' => 'Předplatné', 'quantity' => '1', 'unit' => 'ks', 'unitPrice' => '3000.00'],
			],
		], IssuedDocumentKind::PaymentRequest);
	}


	/** @param array<string, mixed> $override */
	public function issuedPaymentRequest(TenantContext $ctx, array $override = []): InvoiceDto
	{
		return $this->get(IssueInvoiceHandler::class)->handle($ctx, $this->paymentRequestDraft($ctx, $override)->id, null, IssuedDocumentKind::PaymentRequest);
	}


	/**
	 * bankovní pohyb přímo do DB (jako z výpisu) – pro testy párování bez sestavování souboru ABO
	 * @param string $amount kladný = příchozí, záporný = odchozí
	 */
	/**
	 * Plátce DPH od data bez kontroly kolize s doklady (nastavení scénáře; skutečnou cestu testuje VatRegistrationTest).
	 * Vyprázdní identity map, aby se registrace načetla.
	 */
	public function vatPayerSince(TenantContext $ctx, string $from, string $dic = 'CZ8001011234'): void
	{
		$em = $this->get(EntityManagerInterface::class);
		$em->getConnection()->executeStatement(
			"INSERT INTO company_vat_registration (company_id, status, valid_from, dic, tax_period, note, created_at, updated_at) VALUES (?, 'payer', ?, ?, 'month', '', NOW(), NOW())",
			[$ctx->companyId(), $from, $dic],
		);
		$em->clear();
	}


	public function bankTransaction(TenantContext $ctx, int $bankAccountId, string $bookedOn, string $amount, ?string $variableSymbol = null, ?string $counterpartyAccount = null, ?string $counterpartyBankCode = null, ?string $message = null): int
	{
		$account = $this->get(\App\Model\Company\CompanyRepository::class)->getBankAccount($ctx->companyId(), $bankAccountId);
		$tx = new \App\Model\Payment\BankTransaction($account, new \DateTimeImmutable($bookedOn),
			\App\Model\Shared\Money::of(\Brick\Money\Money::of($amount, $account->getCurrency())), 'test-' . bin2hex(random_bytes(6)), \App\Model\Payment\TransactionSource::Manual);
		$tx->describe($counterpartyAccount, $counterpartyBankCode, null, $variableSymbol, null, null, $message, [], null);
		$this->get(\App\Model\Payment\BankTransactionRepository::class)->add($tx);
		$this->get(\App\Application\Shared\Transaction::class)->flush();
		return $tx->getId();
	}
}
