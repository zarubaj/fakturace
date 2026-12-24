<?php

declare(strict_types=1);

namespace App\Presentation\Vat;

use App\Application\Shared\ValidationFailed;
use App\Application\Vat\GetVatSummaryQuery;
use App\Presentation\UI\SecuredPresenter;
use Nette\Application\Attributes\Persistent;


/** Finance → DPH: přehled za zdaňovací období (podklad pro přiznání, kontrolní a souhrnné hlášení – ne podání). */
final class VatPresenter extends SecuredPresenter
{
	#[Persistent]
	public ?string $period = null;


	public function __construct(
		private readonly GetVatSummaryQuery $summary,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		try {
			$report = $this->summary->handle($this->tenant(), $this->period !== null ? ['period' => $this->period] : []);
		} catch (ValidationFailed) {
			$this->redirect('this', ['period' => null]);
		}
		$this->template->report = $report;
		[$from] = GetVatSummaryQuery::range($report->period);
		$quarter = str_contains($report->period, 'Q');
		$this->template->previous = GetVatSummaryQuery::periodOf($from->modify($quarter ? '-3 months' : '-1 month'), $quarter ? 'quarter' : 'month');
		$this->template->next = GetVatSummaryQuery::periodOf($from->modify($quarter ? '+3 months' : '+1 month'), $quarter ? 'quarter' : 'month');
		$this->template->other = GetVatSummaryQuery::periodOf($from, $quarter ? 'month' : 'quarter');
	}
}
