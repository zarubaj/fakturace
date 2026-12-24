<?php

declare(strict_types=1);

namespace App\Presentation\Finance;

use App\Application\Company\GetCompanySettingsQuery;
use App\Application\Company\ListBankAccountsQuery;
use App\Application\Finance\CashJournalQuery;
use App\Application\Finance\IncomeExpenseStatsQuery;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Pdf\PdfOptions;
use App\Application\Pdf\PdfRenderer;
use App\Application\Shared\DownloadFile;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\Clock;
use App\Presentation\UI\CategoryOptions;
use App\Presentation\UI\SecuredPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Responses\CallbackResponse;
use Nette\Application\UI\Form;
use Nette\Http\IRequest;
use Nette\Http\IResponse;


/** Finance → Příjmy a výdaje: statistika podle kategorií a měsíců, peněžní deník s exportem CSV a PDF. */
final class FinancePresenter extends SecuredPresenter
{
	#[Persistent]
	public ?string $year = null;

	#[Persistent]
	public ?string $month = null;

	#[Persistent]
	public ?string $category = null;

	#[Persistent]
	public ?string $account = null;


	public function __construct(
		private readonly IncomeExpenseStatsQuery $stats,
		private readonly CashJournalQuery $journal,
		private readonly ListCategoriesQuery $categories,
		private readonly ListBankAccountsQuery $bankAccounts,
		private readonly GetCompanySettingsQuery $company,
		private readonly PdfRenderer $pdf,
		private readonly Clock $clock,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$stats = $this->stats->handle($this->tenant(), $this->period());
		$this->template->stats = $stats;
		$max = 1.0;
		foreach ($stats->months as $m) {
			$max = max($max, (float) $m->income, (float) $m->expense);
		}
		$this->template->monthMax = $max;
		$this->template->years = $this->years();
	}


	public function renderJournal(): void
	{
		$this->template->journal = $this->journal->handle($this->tenant(), $this->filter());
		$this->template->years = $this->years();
	}


	public function actionExport(string $format = 'csv'): void
	{
		try {
			$file = $format === 'pdf' ? $this->journalPdf() : $this->journal->csv($this->tenant(), $this->filter());
		} catch (ValidationFailed) {
			$this->error();
		}
		$this->sendResponse(new CallbackResponse(static function (IRequest $request, IResponse $response) use ($file): void {
			$response->setContentType($file->mimeType);
			$response->setHeader('Content-Disposition', 'attachment; filename="' . addcslashes($file->filename, '"\\') . '"');
			$response->setHeader('Cache-Control', 'private, no-store');
			echo $file->content;
		}));
	}


	private function journalPdf(): DownloadFile
	{
		$journal = $this->journal->handle($this->tenant(), $this->filter());
		$company = $this->company->handle($this->tenant());
		$template = $this->createTemplate();
		\assert($template instanceof \Nette\Bridges\ApplicationLatte\Template);
		$template->setFile(__DIR__ . '/journalPdf.latte');
		$template->journal = $journal;
		$template->company = $company;
		$template->categoryName = $this->categoryName();
		$html = $template->renderToString();
		$content = $this->pdf->render($html, new PdfOptions(
			title: (string) $this->translator->translate('ui.finance.journal.title'),
			author: $company->name,
			footerText: $company->name . ' – ' . $this->translator->translate('ui.finance.journal.title'),
			landscape: true,
		));
		return new DownloadFile(sprintf('penezni-denik-%s-%s.pdf', $journal->from, $journal->to), 'application/pdf', $content);
	}


	protected function createComponentFilterForm(): Form
	{
		$form = $this->createForm(protect: false);
		$form->setMethod('GET');
		$years = $this->years();
		$form->addSelect('year', 'ui.invoice.filter.year', array_combine($years, $years))->setTranslator(null);
		$months = [];
		for ($m = 1; $m <= 12; $m++) {
			$months[$m] = $this->translator->translate('ui.finance.months.' . $m);
		}
		$form->addSelect('month', 'ui.finance.month', $months)->setTranslator(null)->setPrompt($this->translator->translate('ui.finance.whole_year'));
		if ($this->getAction() === 'journal') {
			$form->addSelect('category', 'ui.invoice.form.category', CategoryOptions::build($this->categories->handle($this->tenant())))
				->setTranslator(null)->setPrompt($this->translator->translate('ui.finance.all_categories'))->checkDefaultValue(false);
			$accounts = [];
			foreach ($this->bankAccounts->handle($this->tenant()) as $account) {
				$accounts[$account->id] = $account->name;
			}
			$form->addSelect('account', 'ui.bank.account', $accounts)->setTranslator(null)->setPrompt($this->translator->translate('ui.finance.all_accounts'));
		}
		$form->setDefaults([
			'year' => $this->selectedYear(),
			'month' => $this->selectedMonth(),
			'category' => $this->category !== null && ctype_digit($this->category) ? (int) $this->category : null,
			'account' => $this->account !== null && ctype_digit($this->account) && isset($accounts[(int) $this->account]) ? (int) $this->account : null,
		]);
		$form->addSubmit('filter', 'ui.invoice.filter.submit');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->year = (string) $values['year'];
			$this->month = $values['month'] !== null ? (string) $values['month'] : null;
			$this->category = isset($values['category']) ? (string) $values['category'] : null;
			$this->account = isset($values['account']) ? (string) $values['account'] : null;
			$this->redirect('this');
		};
		return $form;
	}


	/** @return array<string, int> */
	private function period(): array
	{
		return ['year' => $this->selectedYear()] + ($this->selectedMonth() !== null ? ['month' => $this->selectedMonth()] : []);
	}


	/** @return array<string, int> */
	private function filter(): array
	{
		$filter = $this->period();
		if ($this->category !== null && ctype_digit($this->category)) {
			$filter['categoryId'] = (int) $this->category;
		}
		if ($this->account !== null && ctype_digit($this->account)) {
			$filter['bankAccountId'] = (int) $this->account;
		}
		return $filter;
	}


	private function selectedYear(): int
	{
		$current = (int) $this->clock->today()->format('Y');
		return $this->year !== null && ctype_digit($this->year) && (int) $this->year >= $current - 10 && (int) $this->year <= $current + 1 ? (int) $this->year : $current;
	}


	private function selectedMonth(): ?int
	{
		return $this->month !== null && ctype_digit($this->month) && (int) $this->month >= 1 && (int) $this->month <= 12 ? (int) $this->month : null;
	}


	private function categoryName(): ?string
	{
		if ($this->category === null || !ctype_digit($this->category)) {
			return null;
		}
		foreach ($this->categories->handle($this->tenant()) as $c) {
			if ($c->id === (int) $this->category) {
				return $c->path;
			}
		}
		return null;
	}


	/** @return list<int> */
	private function years(): array
	{
		$current = (int) $this->clock->today()->format('Y');
		return range($current, $current - 5);
	}
}
