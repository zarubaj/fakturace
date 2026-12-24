<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Audit\AuditChannel;
use App\Model\Recurring\RecurringDocumentRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Plánovač pravidelných dokladů (bin/console recurring:run z cronu): pro každou aktivní šablonu, které
 * nastal den vystavení, vystaví doklady za všechna zmeškaná období – nejvýše CatchUpLimit za běh (zbytek další den).
 * Každý doklad ve vlastní transakci se zámkem šablony; chyba jedné šablony se zapíše do `last_error` a auditu
 * a neblokuje ostatní. Čas jen z Clock.
 */
final class RunRecurringDocumentsHandler
{
	public const int CatchUpLimit = 12;


	public function __construct(
		private readonly RecurringDocumentRepository $templates,
		private readonly IssueRecurringDocumentHandler $issue,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @return array{issued: int, failed: int, templates: int} */
	public function handle(?\DateTimeImmutable $date = null, ?int $companyId = null): array
	{
		$date ??= $this->clock->today();
		$issued = 0;
		$failed = 0;
		$ids = $this->templates->listDueIds($date, $companyId);
		foreach ($ids as $id) {
			$template = $this->templates->getById($id);
			$ctx = new TenantContext($template->getCompany()->getAccountId(), null, $template->getCompany()->getId(), AuditChannel::Cli);
			for ($n = 0; $n < self::CatchUpLimit; $n++) {
				$next = $template->getNextIssueOn();
				if (!$template->isActive() || $next === null || $next > $date) {
					break;
				}
				try {
					$this->issue->issueNext($ctx, $template);
					$issued++;
				} catch (DomainError $e) {
					$failed++;
					$template = $this->templates->getById($id); // po rollbacku znovu načíst
					$this->transaction->run(function () use ($ctx, $template, $e): void {
						$template->fail($e->errorCode, $e->params, $this->clock->now());
						$this->audit->record($ctx, 'recurring.failed', 'recurring_document', $template->getId(), ['error' => $e->errorCode, 'params' => $e->params]);
					});
					break;
				}
			}
		}
		return ['issued' => $issued, 'failed' => $failed, 'templates' => count($ids)];
	}
}
