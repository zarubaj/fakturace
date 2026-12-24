<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Recurring\RecurringDocument;
use App\Model\Recurring\RecurringDocumentRepository;


/** Založení, úprava (platí pro budoucí doklady) a smazání šablony pravidelného dokladu (vystavené doklady zůstávají). */
final class SaveRecurringDocumentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly RecurringDocumentRepository $templates,
		private readonly RecurringDocumentMapper $mapper,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input RecurringInputs::template() */
	public function handle(TenantContext $ctx, ?int $id, array $input): RecurringDocumentDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $id, $input): RecurringDocumentDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$data = $this->mapper->map($ctx, $company, $input);
			if ($id === null) {
				$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
				$template = new RecurringDocument($company, $user, $data);
				$this->templates->add($template);
			} else {
				$template = $this->templates->get($company->getId(), $id);
				$template->update($data);
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'recurring.created' : 'recurring.updated', 'recurring_document', $template->getId(), [
				'name' => $template->getName(),
				'outputType' => $template->getOutputType()->value,
				'nextIssueOn' => $template->getNextIssueOn()?->format('Y-m-d'),
			]);
			return RecurringDocumentDto::from($template);
		});
	}


	public function delete(TenantContext $ctx, int $id): void
	{
		$ctx->requireScope('invoices:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$template = $this->templates->get($company->getId(), $id);
			$this->audit->record($ctx, 'recurring.deleted', 'recurring_document', $id, ['name' => $template->getName(), 'occurrences' => $template->getOccurrences()]);
			$this->templates->remove($template);
		});
	}
}
