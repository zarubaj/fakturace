<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Schema\InputValidator;
use App\Application\Schema\S;
use App\Application\Shared\AuditLog;
use App\Application\Shared\ValidationFailed;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Company\PaymentMethodCode;
use App\Model\Document\Document;
use App\Model\Document\DocumentType;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Založení (id = null) nebo úprava přijatého dokladu. Koncept zůstane ke schválení / dokončení, s `record: true`
 * se rovnou zaevidovaná. Zaevidovaný doklad jde upravovat dál (audit document.received_updated);
 * typ (faktura / účtenka) se po založení nemění.
 */
final class SaveReceivedDocumentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly ReceivedDocumentMapper $mapper,
		private readonly RecordReceivedDocumentHandler $recorder,
		private readonly AttachmentService $attachments,
		private readonly DocumentCalculator $calculator,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input ReceivedInputs::document() */
	public function handle(TenantContext $ctx, ?int $id, array $input, bool $record = false): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		if (array_key_exists('record', $input)) {
			$record = $record || (bool) $input['record'];
			unset($input['record']);
		}
		$files = [];
		if (array_key_exists('attachments', $input)) {
			foreach (InputValidator::validate(S::object(['attachments' => S::listOf(ReceivedInputs::attachment())->max(Document::MaxAttachments)]), ['attachments' => $input['attachments']])['attachments'] ?? [] as $i => $file) {
				/** @var array{filename: string, content: string} $file */
				$content = base64_decode($file['content'], true);
				$files[] = [$file['filename'], $content === false ? throw ValidationFailed::field("attachments.$i.content", 'base64') : $content];
			}
			unset($input['attachments']);
		}
		return $this->transaction->run(function () use ($ctx, $id, $input, $record, $files): ReceivedDocumentDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			[$type, $data] = $this->mapper->map($ctx, $company, $input);
			if ($id === null) {
				$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
				$document = new Document($company, $type, $user, $data, $this->calculator);
				$this->documents->add($document);
				$this->transaction->flush();
				$this->audit->record($ctx, 'document.received_created', 'document', $document->getId(), [
					'type' => $type->value, 'supplier' => $document->getSupplier()->name, 'supplierNumber' => $document->getSupplierNumber(),
					'total' => (string) $document->getTotal()->getAmount(),
				]);
			} else {
				$document = $this->documents->get($company->getId(), $id, DocumentDirection::Received);
				if ($document->getType() !== $type) {
					throw new DomainError('received.type_immutable');
				}
				$document->updateReceived($data, $this->calculator);
				$this->transaction->flush();
				$this->audit->record($ctx, 'document.received_updated', 'document', $id, [
					'supplierNumber' => $document->getSupplierNumber(),
					'total' => (string) $document->getTotal()->getAmount(),
				]);
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			foreach ($files as [$filename, $content]) {
				$this->attachments->attach($document, $filename, $content, $user);
			}
			if ($files !== []) {
				$this->transaction->flush();
			}
			if ($record && $document->isDraft()) {
				$this->recorder->recordDocument($ctx, $document);
				// účtenka placená hotově je uhrazená datem nákupu; kartou se páruje s bankou
				if ($document->getType() === DocumentType::Receipt && $document->getPaymentMethod()?->getCode() === PaymentMethodCode::Cash
					&& $document->getPayments() === []) {
					$document->recordPayment($document->getIssueDate(), $document->getTotal(), null, $document->getPaymentMethod(), '', $user);
					$this->transaction->flush();
					$this->audit->record($ctx, 'payment.recorded', 'document', $document->getId(), [
						'amount' => (string) $document->getTotal()->getAmount(), 'paidOn' => $document->getIssueDate()->format('Y-m-d'), 'cash' => true,
					]);
				}
			}
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}
}
