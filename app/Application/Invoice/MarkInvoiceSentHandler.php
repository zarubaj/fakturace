<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Company\CompanyMapper;
use App\Application\Mail\MailInputs;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Mail\DocumentDelivery;
use App\Model\Mail\MailRepository;
use App\Model\Shared\Clock;


/** Ruční označení „odesláno“ (doklad odešel mimo aplikaci): záznam odeslání a zámek dokladu. */
final class MarkInvoiceSentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly MailRepository $mail,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input MailInputs::markSent() */
	public function handle(TenantContext $ctx, int $id, array $input = [], IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('mail:send');
		$v = InputValidator::validate(MailInputs::markSent(), $input);
		$now = $this->clock->now();
		$sentAt = isset($v['sentAt'])
			? Formats::parseDate(CompanyMapper::str($v['sentAt']), 'sentAt')->setTime((int) $now->format('G'), (int) $now->format('i'))
			: $now;
		$sentAt = min($sentAt, $now);
		$note = CompanyMapper::strOrNull($v['note'] ?? null);
		return $this->transaction->run(function () use ($ctx, $kind, $id, $sentAt, $now, $note): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$document->markSent($sentAt, $now);
			$this->mail->add(DocumentDelivery::manual($document, $sentAt, $note, $user, $ctx->channel));
			$this->audit->record($ctx, 'document.marked_sent', 'document', $id, ['sentAt' => $sentAt->format(\DATE_ATOM), 'note' => $note]);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
