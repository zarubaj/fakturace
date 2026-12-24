<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplateType;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Automatické odeslání faktury vystavené po úhradě výzvy k úhradě. Faktura se zařadí do fronty
 * v transakci s platbou (queue) a odešle se až po jejím commitu (dispatch – volá služba, která platbu zapsala), synchronně
 * přes SendInvoiceEmailHandler se šablonou invoice_from_proforma. Limity: nejvýše PerAction e-mailů na jednu akci
 * (např. import výpisu) a PerHour za hodinu na firmu; co se nevejde nebo selže, zůstane neodeslané (záznam
 * v historii odeslání / audit) a odešle se hromadně ze seznamu čekajících (sendPending). Fronta e-mailů (mail:dispatch)
 * ji může později nahradit bez změny nastavení.
 */
final class ProformaInvoiceMailService
{
	public const int PerAction = 20;
	public const int PerHour = 100;

	/** @var list<int> */
	private array $queue = [];


	public function __construct(
		private readonly SendInvoiceEmailHandler $send,
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly MailRepository $mail,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** faktura z výzvy k odeslání po commitu (volá IssueInvoiceFromProformaHandler při automatickém vystavení) */
	public function queue(int $invoiceId): void
	{
		$this->queue[] = $invoiceId;
	}


	/** odešle fakturu z fronty (po commitu transakce s platbou); vrací počet odeslaných */
	public function dispatch(TenantContext $ctx): int
	{
		$ids = $this->queue;
		$this->queue = [];
		return $ids === [] ? 0 : $this->sendAll($ctx, $ids);
	}


	/** hromadné odeslání neodeslaných faktur z výzev firmy (přehled, API); vrací počet odeslaných */
	public function sendPending(TenantContext $ctx): int
	{
		$ctx->requireScope('mail:send');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->sendAll($ctx, $this->documents->listUnsentFromProforma($company->getId(), self::PerAction));
	}


	/** @return int počet faktur z výzev, které čekají na odeslání */
	public function countPending(TenantContext $ctx): int
	{
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return count($this->documents->listUnsentFromProforma($company->getId(), 1000));
	}


	/** @param list<int> $ids */
	private function sendAll(TenantContext $ctx, array $ids): int
	{
		$sent = 0;
		foreach (array_slice($ids, 0, self::PerAction) as $id) {
			$reason = $this->sendDocument($ctx, $id, IssuedDocumentKind::Invoice, MailTemplateType::InvoiceFromProforma);
			if ($reason === null) {
				$sent++;
			} elseif ($reason === 'no_smtp' || $reason === 'hourly_limit') {
				break;
			}
		}
		return $sent;
	}


	/**
	 * Automatické odeslání jednoho vystaveného dokladu (faktura z výzvy, doklad z pravidelné šablony) s hodinovým
	 * limitem firmy. Vrací null = odesláno, jinak důvod (no_smtp, hourly_limit, kód chyby); důvod zapíše do auditu.
	 */
	public function sendDocument(TenantContext $ctx, int $id, IssuedDocumentKind $kind, ?MailTemplateType $template = null): ?string
	{
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$settings = $this->mail->findSettings($company->getId());
		$reason = match (true) {
			$settings === null || !$settings->isUsable() => 'no_smtp',
			$this->mail->countEmailsSince($company->getId(), $this->clock->now()->modify('-1 hour')) >= self::PerHour => 'hourly_limit',
			default => null,
		};
		if ($reason === null) {
			try {
				$this->send->handle($ctx, $id, $template === null ? [] : ['templateType' => $template->value], $kind);
				return null;
			} catch (DomainError $e) {
				// neúspěšné SMTP odeslání už je v historii odeslání; ostatní (bez příjemce, duplicita, oprávnění) jen v auditu
				$reason = $e->errorCode;
			}
		}
		$this->transaction->run(fn() => $this->audit->record($ctx, 'document.auto_send_skipped', 'document', $id, ['reason' => $reason]));
		return $reason;
	}
}
