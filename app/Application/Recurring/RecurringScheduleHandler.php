<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Recurring\RecurringDocument;
use App\Model\Recurring\RecurringDocumentRepository;


/** Pozastavení, obnovení a přeskočení příštího období šablony. */
final class RecurringScheduleHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly RecurringDocumentRepository $templates,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function pause(TenantContext $ctx, int $id): RecurringDocumentDto
	{
		return $this->change($ctx, $id, 'recurring.paused', static fn(RecurringDocument $t) => $t->pause());
	}


	public function resume(TenantContext $ctx, int $id): RecurringDocumentDto
	{
		return $this->change($ctx, $id, 'recurring.resumed', static fn(RecurringDocument $t) => $t->resume());
	}


	public function skip(TenantContext $ctx, int $id): RecurringDocumentDto
	{
		return $this->change($ctx, $id, 'recurring.skipped', static function (RecurringDocument $t): array {
			$period = $t->nextPeriod();
			$t->skip();
			return $period === null ? [] : ['periodFrom' => $period[0]->format('Y-m-d'), 'periodTo' => $period[1]->format('Y-m-d')];
		});
	}


	/** @param callable(RecurringDocument): mixed $change vrací payload auditu (pole), jinak prázdný */
	private function change(TenantContext $ctx, int $id, string $action, callable $change): RecurringDocumentDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $id, $action, $change): RecurringDocumentDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$template = $this->templates->get($company->getId(), $id);
			$this->templates->lock($template);
			$payload = $change($template);
			$this->audit->record($ctx, $action, 'recurring_document', $id, is_array($payload) ? $payload : []);
			return RecurringDocumentDto::from($template);
		});
	}
}
