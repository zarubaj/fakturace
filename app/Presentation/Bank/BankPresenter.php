<?php

declare(strict_types=1);

namespace App\Presentation\Bank;

use App\Application\Bank\AssignBankTransactionHandler;
use App\Application\Bank\CategorizeBankTransactionHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Presentation\UI\CategoryOptions;
use App\Application\Bank\BankInputs;
use App\Application\Bank\BankTransactionDetailDto;
use App\Application\Bank\GetBankTransactionQuery;
use App\Application\Bank\IgnoreBankTransactionHandler;
use App\Application\Bank\ImportBankStatementHandler;
use App\Application\Bank\ListBankStatementImportsQuery;
use App\Application\Bank\ListBankTransactionsQuery;
use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Bank\UnassignBankTransactionHandler;
use App\Application\Company\BankAccountDto;
use App\Application\Company\ListBankAccountsQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Presentation\Format\MoneyFormatter;
use App\Presentation\UI\SecuredPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;


/** Banka: pohyby na účtech firmy, import výpisů a párování plateb s fakturami. */
final class BankPresenter extends SecuredPresenter
{
	/** řetězec, protože prázdná volba GET filtru posílá „account=“ (typ ?int by skončil 404) */
	#[Persistent]
	public ?string $account = null;

	#[Persistent]
	public ?string $status = null;

	#[Persistent]
	public ?string $q = null;

	#[Persistent]
	public ?int $import = null;

	#[Persistent]
	public int $page = 1;

	private ?BankTransactionDetailDto $detail = null;

	/** @var list<BankAccountDto>|null */
	private ?array $accounts = null;


	public function __construct(
		private readonly ListBankTransactionsQuery $transactions,
		private readonly GetBankTransactionQuery $getTransaction,
		private readonly ImportBankStatementHandler $importStatement,
		private readonly ListBankStatementImportsQuery $imports,
		private readonly AssignBankTransactionHandler $assign,
		private readonly UnassignBankTransactionHandler $unassign,
		private readonly IgnoreBankTransactionHandler $ignore,
		private readonly MatchBankTransactionsHandler $match,
		private readonly ListBankAccountsQuery $bankAccounts,
		private readonly MoneyFormatter $money,
		private readonly CategorizeBankTransactionHandler $categorize,
		private readonly ListCategoriesQuery $categories,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$status = $this->status !== null && in_array($this->status, BankInputs::Statuses, true) ? $this->status : null;
		$this->template->result = $this->transactions->handle($this->tenant(), [
			'bankAccountId' => $this->accountId(),
			'status' => $status,
			'importId' => $this->import,
			'query' => $this->q,
			'page' => max(1, $this->page),
			'limit' => 25,
		]);
		$this->template->accounts = $this->accounts();
		$this->template->recentImports = $this->imports->handle($this->tenant(), 5);
		$this->template->filtered = $this->accountId() !== null || $status !== null || $this->q !== null || $this->import !== null;
		$this->redrawControl('list');
	}


	public function renderImports(): void
	{
		$this->template->imports = $this->imports->handle($this->tenant(), 200);
	}


	public function actionDetail(int $id): void
	{
		try {
			$this->detail = $this->getTransaction->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'default');
		}
	}


	public function renderDetail(): void
	{
		$this->template->detail = $this->detail;
	}


	// ---------------------------------------------------------------- import

	protected function createComponentImportForm(): Form
	{
		$form = $this->createForm();
		$accounts = [];
		foreach ($this->accounts() as $account) {
			$accounts[$account->id] = $account->name . ' (' . $account->formatted() . ')';
		}
		$upload = $form->addUpload('file', 'ui.bank.import.file');
		$upload->setRequired('validation.required')
			->setOption('description', 'ui.bank.import.file_hint');
		$form->addSelect('bankAccountId', 'ui.bank.import.account', $accounts)
			->setPrompt('ui.bank.import.account_auto')->setOption('col', 'half');
		$formats = [];
		foreach ($this->imports->formats() as $format) {
			$formats[$format] = 'ui.bank.format.' . $format;
		}
		$form->addSelect('format', 'ui.bank.import.format', $formats)
			->setPrompt('ui.bank.import.format_auto')->setOption('col', 'half');
		$form->addSubmit('send', 'ui.bank.import.submit');
		$form->onSuccess[] = function (Form $form, array $values) use ($upload): void {
			$file = $values['file'];
			\assert($file instanceof FileUpload);
			if (!$file->isOk()) {
				$upload->addError($this->translator->translate('ui.bank.import.upload_failed'));
				return;
			}
			try {
				$result = $this->importStatement->handle($this->tenant(), [
					'content' => base64_encode((string) $file->getContents()),
					'filename' => $file->getUntrustedName(),
					'format' => $values['format'],
					'bankAccountId' => $values['bankAccountId'],
				]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form, fieldMap: ['content' => 'file']);
				$this->template->openImport = true;
				return;
			}
			$this->flash('ui.bank.flash.imported', 'success', [
				'imported' => $result->importedCount,
				'duplicates' => $result->duplicateCount,
				'matched' => $result->matchedCount,
				'categorized' => $result->categorizedCount,
			]);
			$this->flashSkippedRules($result->skippedCount, $result->skippedRules);
			$importId = count($result->imports) === 1 ? $result->imports[0]->id : null;
			$this->redirect('default', ['import' => $importId, 'account' => null, 'status' => null, 'q' => null, 'page' => 1]);
		};
		return $form;
	}


	// ---------------------------------------------------------------- filtr a párování

	protected function createComponentFilterForm(): Form
	{
		$form = $this->createForm(protect: false);
		$form->setMethod('GET');
		$accounts = [];
		foreach ($this->accounts() as $account) {
			$accounts[$account->id] = $account->name;
		}
		$form->addSelect('account', 'ui.bank.filter.account', $accounts)->setPrompt('ui.bank.filter.all_accounts')
			->setDefaultValue(isset($accounts[(int) $this->accountId()]) ? $this->accountId() : null);
		$statuses = [];
		foreach (BankInputs::Statuses as $status) {
			$statuses[$status] = 'ui.bank.status.' . $status;
		}
		$form->addSelect('status', 'ui.bank.filter.status', $statuses)->setPrompt('ui.bank.filter.all_statuses')
			->setDefaultValue($this->status !== null && isset($statuses[$this->status]) ? $this->status : null);
		$form->addText('q', 'ui.bank.filter.query')->setDefaultValue($this->q)
			->setHtmlAttribute('placeholder', $this->translator->translate('ui.bank.filter.query_placeholder'))
			->setHtmlAttribute('data-shortcut', 'search');
		$form->addSubmit('search', 'ui.common.search');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->account = $values['account'] !== null ? (string) $values['account'] : null;
			$this->status = $values['status'] !== null ? (string) $values['status'] : null;
			$this->q = trim((string) $values['q']) ?: null;
			$this->import = null;
			$this->page = 1;
			$this->isAjax() ? $this->redrawControl('list') : $this->redirect('this');
		};
		return $form;
	}


	public function handleMatch(): void
	{
		try {
			$result = $this->match->handle($this->tenant(), ['bankAccountId' => $this->accountId()]);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash($result->matchedCount > 0 ? 'ui.bank.flash.matched' : 'ui.bank.flash.nothing_matched', $result->matchedCount > 0 ? 'success' : 'info', [
			'matched' => $result->matchedCount,
			'checked' => $result->checkedCount,
		]);
		$this->redirect('this');
	}


	// ---------------------------------------------------------------- detail transakce

	protected function createComponentAssignForm(): Form
	{
		$form = $this->createForm();
		$detail = $this->detail;
		$items = [];
		foreach ($detail->candidates ?? [] as $candidate) {
			$items[$candidate->documentId] = sprintf(
				'%s – %s – %s',
				$candidate->number,
				$candidate->customerName,
				$this->money->format($candidate->remainingAmount, $candidate->currency),
			);
		}
		// položky jsou data (čísla faktur, jména), ne klíče překladu
		$form->addSelect('documentId', 'ui.bank.assign.document', $items)->setTranslator(null)
			->setCaption($this->translator->translate('ui.bank.assign.document'))
			->setPrompt($this->translator->translate('ui.bank.assign.document_prompt'))
			->setRequired($this->translator->translate('validation.required'))->setOption('col', 'half');
		$form->addText('amount', 'ui.bank.assign.amount')->setOption('col', 'third')
			->setOption('description', 'ui.bank.assign.amount_hint')
			->setDefaultValue($detail !== null ? $detail->transaction->unassignedAmount : null);
		$form->addSubmit('send', 'ui.bank.assign.submit');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$amount = trim(str_replace([' ', "\u{a0}", ','], ['', '', '.'], (string) $values['amount']));
			$this->assignTo($form, (int) $values['documentId'], $amount !== '' ? $amount : null);
		};
		return $form;
	}


	/** rychlé přiřazení z tabulky kandidátů (výchozí částka) */
	public function handleAssign(int $documentId): void
	{
		$this->assignTo(null, $documentId, null);
	}


	public function handleUnassign(int $paymentId): void
	{
		try {
			$this->unassign->handle($this->tenant(), $this->detailId(), $paymentId);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.bank.flash.unassigned');
		$this->redirect('this');
	}


	public function handleIgnore(bool $ignored): void
	{
		try {
			$this->ignore->handle($this->tenant(), $this->detailId(), ['ignored' => $ignored]);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash($ignored ? 'ui.bank.flash.ignored' : 'ui.bank.flash.unignored');
		$this->redirect('this');
	}


	private function assignTo(?Form $form, int $documentId, ?string $amount): void
	{
		try {
			$detail = $this->assign->handle($this->tenant(), $this->detailId(), ['documentId' => $documentId, 'amount' => $amount]);
		} catch (ValidationFailed $e) {
			if ($form !== null) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->flashMessage(implode(' ', array_map($this->errors->fieldMessage(...), $e->errors)), 'error');
			$this->redirect('this');
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.bank.flash.assigned', 'success', ['status' => $this->translator->translate('ui.bank.status.' . $detail->transaction->matchStatus)]);
		$this->redirect('this');
	}


	private function detailId(): int
	{
		return $this->detail?->transaction->id ?? $this->error();
	}


	private function accountId(): ?int
	{
		return $this->account !== null && ctype_digit($this->account) ? (int) $this->account : null;
	}


	/** zařazení pohybu bez dokladu do kategorie */
	protected function createComponentCategorizeForm(): Form
	{
		\assert($this->detail !== null);
		$t = $this->detail->transaction;
		$form = $this->createForm();
		$form->addSelect('categoryId', 'ui.bank.categorize.category', CategoryOptions::build(
			$this->categories->handle($this->tenant(), ['direction' => $t->isIncoming() ? 'income' : 'expense']), [$t->categoryId],
		))->setTranslator(null)->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false)->setRequired('validation.required')
			->setOption('col', 'half');
		$form->addText('note', 'ui.bank.categorize.note')->setMaxLength(255)->setOption('col', 'half');
		$form->addSubmit('send', 'ui.bank.categorize.submit');
		$form->setDefaults(['categoryId' => $t->categoryId, 'note' => $t->note]);
		$form->onSuccess[] = function (Form $form, array $values) use ($t): void {
			try {
				$this->categorize->handle($this->tenant(), $t->id, ['categoryId' => $values['categoryId'], 'note' => $values['note']]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.bank.flash.categorized');
			$this->redirect('this');
		};
		return $form;
	}


	public function handleUncategorize(): void
	{
		try {
			$this->categorize->handle($this->tenant(), (int) $this->getParameter('id'), []);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.bank.flash.uncategorized');
		$this->redirect('this');
	}


	/** @return list<BankAccountDto> */
	private function accounts(): array
	{
		// pokladny nemají výpisy
		return $this->accounts ??= array_values(array_filter($this->bankAccounts->handle($this->tenant()), static fn($a) => $a->type === 'bank'));
	}
}
