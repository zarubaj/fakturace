<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\DownloadFile;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentAttachment;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\File\FileStorage;
use App\Model\Shared\Clock;
use App\Model\Shared\NotFound;


/** Přílohy přijatého dokladu: přidání (base64), odebrání, hlavní příloha, stažení. */
final class DocumentAttachmentsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly AttachmentService $store,
		private readonly FileStorage $storage,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input ReceivedInputs::attachment() */
	public function add(TenantContext $ctx, int $documentId, array $input): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		$v = InputValidator::validate(ReceivedInputs::attachment(), $input);
		$content = base64_decode((string) $v['content'], true);
		if ($content === false) {
			throw \App\Application\Shared\ValidationFailed::field('content', 'base64');
		}
		return $this->addContent($ctx, $documentId, (string) $v['filename'], $content);
	}


	/** soubor z webového formuláře (už dekódovaný) */
	public function addContent(TenantContext $ctx, int $documentId, string $filename, string $content): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		return $this->transaction->run(function () use ($ctx, $documentId, $filename, $content): ReceivedDocumentDto {
			$document = $this->document($ctx, $documentId);
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$attachment = $this->store->attach($document, $filename, $content, $user);
			$this->transaction->flush();
			$this->audit->record($ctx, 'document.attachment_added', 'document', $documentId, [
				'attachmentId' => $attachment->getId(), 'filename' => $attachment->getFile()->getFilename(),
			]);
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}


	public function remove(TenantContext $ctx, int $documentId, int $attachmentId): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		return $this->transaction->run(function () use ($ctx, $documentId, $attachmentId): ReceivedDocumentDto {
			$document = $this->document($ctx, $documentId);
			$attachment = $this->attachment($document, $attachmentId);
			$filename = $attachment->getFile()->getFilename();
			$this->store->detach($document, $attachment);
			$this->transaction->flush();
			$this->audit->record($ctx, 'document.attachment_removed', 'document', $documentId, ['filename' => $filename]);
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}


	public function setPrimary(TenantContext $ctx, int $documentId, int $attachmentId): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		return $this->transaction->run(function () use ($ctx, $documentId, $attachmentId): ReceivedDocumentDto {
			$document = $this->document($ctx, $documentId);
			$document->setPrimaryAttachment($this->attachment($document, $attachmentId));
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}


	/** @throws NotFound */
	public function download(TenantContext $ctx, int $documentId, int $attachmentId): DownloadFile
	{
		$ctx->requireScope('expenses:read');
		$file = $this->attachment($this->document($ctx, $documentId), $attachmentId)->getFile();
		$content = $this->storage->read($file->getPath()) ?? throw NotFound::entity('attachment', $attachmentId);
		return new DownloadFile($file->getFilename(), $file->getMime(), $content);
	}


	private function document(TenantContext $ctx, int $documentId): Document
	{
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->documents->get($company->getId(), $documentId, DocumentDirection::Received);
	}


	private function attachment(Document $document, int $attachmentId): DocumentAttachment
	{
		return $document->findAttachment($attachmentId) ?? throw NotFound::entity('attachment', $attachmentId);
	}
}
