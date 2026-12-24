<?php

declare(strict_types=1);

namespace App\Presentation\Tax;

use App\Application\Shared\ValidationFailed;
use App\Application\Tax\BreakdownLineDto;
use App\Application\Tax\GetLegislationParametersQuery;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Application\Tax\LegalParameterDto;
use App\Application\Tax\LegislationParametersDto;
use App\Application\Tax\ListTaxYearsQuery;
use App\Application\Tax\RecalculateClosedYearHandler;
use App\Application\Tax\SaveTaxYearProfileHandler;
use App\Application\Tax\TaxInputs;
use App\Application\Tax\TaxOverviewDto;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Presentation\Format\DateFormatter;
use App\Presentation\Format\MoneyFormatter;
use App\Presentation\Invoice\InvoicePresenter;
use App\Presentation\UI\SecuredPresenter;
use Contributte\FormMultiplier\Multiplier;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Forms\Container;


/**
 * Daňový přehled (Finance): přepínač roku, „stav k“ a odhad za celý rok. Fyzická osoba: příjmy a limity, daňový
 * profil, výsledek s rozpisem. Právnická osoba: fakturované výnosy, limity a informační parametry roku.
 * Orientační výpočet – vše přes aplikační služby jako REST a MCP.
 */
final class TaxPresenter extends SecuredPresenter
{
	public const array Months = ['main', 'side', 'none'];

	#[Persistent]
	public ?string $asOf = null;

	#[Persistent]
	public bool $projection = false;

	private int $year;

	private ?TaxOverviewDto $overview = null;

	private ?LegislationParametersDto $parameters = null;


	public function __construct(
		private readonly GetTaxOverviewQuery $getOverview,
		private readonly ListTaxYearsQuery $listYears,
		private readonly SaveTaxYearProfileHandler $saveProfile,
		private readonly RecalculateClosedYearHandler $recalculate,
		private readonly GetLegislationParametersQuery $legislation,
		private readonly MoneyFormatter $money,
		private readonly Clock $clock,
	) {
		parent::__construct();
	}


	public function actionDefault(?int $year = null): void
	{
		$this->year = $year ?? (int) $this->clock->today()->format('Y');
		try {
			$this->overview = $this->getOverview->handle($this->tenant(), $this->year, array_filter([
				'asOf' => $this->asOf, 'projection' => $this->projection ?: null,
			], static fn($v) => $v !== null));
		} catch (ValidationFailed) {
			// rok v budoucnosti nebo neplatné „stav k“ → aktuální rok k dnešku
			$this->redirect('this', ['year' => null, 'asOf' => null, 'projection' => false]);
		} catch (DomainError $e) {
			$this->failWith($e, 'Dashboard:default');
		}
		$this->parameters = $this->legislation->handle($this->tenant(), $this->year, ['legalForm' => $this->overview()->legalForm]);
	}


	public function renderDefault(): void
	{
		$overview = $this->overview();
		$this->template->overview = $overview;
		$this->template->year = $this->year;
		$this->template->years = $this->listYears->handle($this->tenant());
		$this->template->asOfOptions = $this->asOfOptions($overview);
		$entity = $overview->legalForm === 'legal_entity';
		$this->template->entity = $entity;
		$this->template->maxMonth = max(1, ...array_map(static fn($m) => (float) $m->amount, $entity ? $overview->revenueByMonth : $overview->incomeByMonth));
		$this->template->entityInfo = $entity ? $this->entityInfo() : [];
		$this->template->steps = $overview->result !== null ? array_map($this->step(...), $overview->result->breakdown) : [];
		$this->template->legalParameters = $this->parametersByKey($overview);
		$this->template->yearParameters = $this->parameters->parameters ?? [];
		$this->template->hints = $this->hints();
		$this->template->openProfile = $overview->profile === null || $this->getComponent('profileForm')->isSubmitted() !== false;
		if ($this->isAjax()) {
			$this->redrawControl('tax');
		}
	}


	/** přepočet uzavřeného roku podle aktuálních parametrů a dat */
	public function handleRecalculate(): void
	{
		try {
			$this->recalculate->handle($this->tenant(), $this->year);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.tax.flash.recalculated');
		$this->redirectOrRedraw('this', [], 'tax');
		$this->overview = $this->getOverview->handle($this->tenant(), $this->year);
	}


	protected function createComponentAsOfForm(): Form
	{
		$form = $this->createForm(protect: false);
		$form->setMethod('GET');
		$form->addSelect('asOf', 'ui.tax.header.as_of', $this->asOfOptions($this->overview()))->setTranslator(null)
			->checkDefaultValue(false);
		$form->setDefaults(['asOf' => $this->asOf ?? '']);
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->asOf = $values['asOf'] !== '' ? (string) $values['asOf'] : null;
			$this->redirectOrRedraw('this', ['asOf' => $this->asOf], 'tax');
			if ($this->isAjax()) {
				$this->actionDefault($this->year);
			}
		};
		return $form;
	}


	protected function createComponentProfileForm(): Form
	{
		$form = $this->createForm();
		$decimal = '\s*[\d\s]+([.,]\d{1,2})?\s*';
		$form->addSelect('expenseMethod', 'ui.tax.profile.expense_method', ['flat_60' => 'ui.tax.profile.expense_methods.flat_60'])
			->setOption('description', 'ui.tax.profile.expense_hint');
		$form->addCheckbox('applyTaxpayerCredit', 'ui.tax.profile.taxpayer_credit')->setDefaultValue(true)
			->setOption('description', 'ui.tax.profile.taxpayer_credit_hint');
		$form->addInteger('childrenCount', 'ui.tax.profile.children')->setDefaultValue(0)
			->addRule(Form::Range, 'validation.range', [0, 10])->setOption('description', 'ui.tax.profile.children_hint');

		$others = new Multiplier(function (Container $row) use ($decimal): void {
			$row->addSelect('kind', 'ui.tax.profile.other.kind', [
				'employment_s6' => 'ui.tax.profile.other.kinds.employment_s6',
				'other_s10' => 'ui.tax.profile.other.kinds.other_s10',
			]);
			$row->addText('label', 'ui.tax.profile.other.label')->setRequired('validation.required')->setMaxLength(255);
			foreach (['income' => true, 'expenses' => false, 'withheldTax' => false] as $field => $required) {
				$row->addText($field, 'ui.tax.profile.other.' . $field)->setRequired($required ? 'validation.required' : false)
					->setHtmlAttribute('inputmode', 'decimal')
					->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', $decimal);
			}
			$row->addCheckbox('actualToDate', 'ui.tax.profile.other.actual_to_date');
		}, 0, TaxInputs::MaxOtherIncomes);
		$form['otherIncomes'] = $others;
		$others->addCreateButton('ui.tax.profile.other.add')->addClass('btn btn-sm')->setValidationScope([]);
		$others->addRemoveButton('ui.tax.profile.other.remove')->addClass('btn btn-ghost btn-sm text-rose-600')
			->addOnCreateCallback(static fn(\Nette\Forms\Controls\SubmitButton $button) => $button->setValidationScope([]));

		foreach (['mortgageInterest', 'retirementDps', 'retirementDipLife'] as $field) {
			$form->addText($field, 'ui.tax.profile.' . $field)->setDefaultValue('0')->setHtmlAttribute('inputmode', 'decimal')
				->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', $decimal);
		}
		$form->addCheckbox('mortgageContractBefore2021', 'ui.tax.profile.mortgage_before_2021');

		$activity = $form->addContainer('activity');
		for ($m = 1; $m <= 12; $m++) {
			$activity->addHidden("m$m", 'main')->addRule(Form::IsIn, 'validation.invalid', self::Months);
		}
		$form->addSelect('sideActivityReason', 'ui.tax.profile.side_reason', array_combine(
			['employment', 'pension', 'parental', 'care', 'student', 'other'],
			array_map(static fn(string $r): string => 'ui.tax.profile.side_reasons.' . $r, ['employment', 'pension', 'parental', 'care', 'student', 'other']),
		))->setPrompt('ui.tax.profile.side_reason_prompt')->setOption('description', 'ui.tax.profile.side_reason_hint');
		$form->addSubmit('save', 'ui.tax.profile.save');

		$profile = $this->overview?->profile;
		if ($profile !== null) {
			$defaults = $profile->toArray();
			$defaults['otherIncomes'] = array_map(static fn(array $o): array => [
				'kind' => $o['kind'], 'label' => $o['label'], 'income' => self::plain($o['income']), 'expenses' => self::plain($o['expenses']),
				'withheldTax' => self::plain($o['withheldTax']), 'actualToDate' => $o['actualToDate'],
			], $defaults['otherIncomes']);
			foreach (['mortgageInterest', 'retirementDps', 'retirementDipLife'] as $field) {
				$defaults[$field] = self::plain((string) $defaults[$field]);
			}
			foreach ($profile->activityMonths as $i => $type) {
				$defaults['activity']['m' . ($i + 1)] = $type;
			}
			unset($defaults['activityMonths'], $defaults['year'], $defaults['updatedAt']);
			$form->setDefaults($defaults);
		}

		$form->onSuccess[] = function (Form $form, array $values): void {
			if ($form->isSubmitted() !== $form['save']) {
				$this->redrawControl('tax');
				return;
			}
			$input = [
				'expenseMethod' => $values['expenseMethod'],
				'applyTaxpayerCredit' => (bool) $values['applyTaxpayerCredit'],
				'childrenCount' => (int) $values['childrenCount'],
				'otherIncomes' => array_values(array_map(static fn(array $o): array => [
					'kind' => $o['kind'], 'label' => $o['label'], 'income' => InvoicePresenter::decimal((string) $o['income']),
					'expenses' => InvoicePresenter::decimal((string) $o['expenses']), 'withheldTax' => InvoicePresenter::decimal((string) $o['withheldTax']),
					'actualToDate' => (bool) $o['actualToDate'],
				], (array) $values['otherIncomes'])),
				'mortgageInterest' => InvoicePresenter::decimal((string) $values['mortgageInterest']),
				'mortgageContractBefore2021' => (bool) $values['mortgageContractBefore2021'],
				'retirementDps' => InvoicePresenter::decimal((string) $values['retirementDps']),
				'retirementDipLife' => InvoicePresenter::decimal((string) $values['retirementDipLife']),
				'activityMonths' => array_values((array) $values['activity']),
				'sideActivityReason' => $values['sideActivityReason'],
			];
			try {
				$this->overview = $this->saveProfile->handle($this->tenant(), $this->year, $input);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form, fieldMap: ['activityMonths' => 'activity.m1']);
				$this->redrawControl('tax');
				return;
			}
			$this->flash('ui.tax.flash.saved');
			$this->redirectOrRedraw('this', [], 'tax');
			if ($this->isAjax()) {
				$form->reset();
				$this->removeComponent($form);
			}
		};
		return $form;
	}


	private function overview(): TaxOverviewDto
	{
		return $this->overview ?? throw new \LogicException('Přehled není načtený.');
	}


	/** @return array<string, string> '' = dnes, jinak konce uplynulých měsíců probíhajícího roku */
	private function asOfOptions(TaxOverviewDto $overview): array
	{
		if ($overview->closed) {
			return [];
		}
		$today = $this->clock->today();
		$options = ['' => (string) $this->translator->translate('ui.tax.header.today', ['date' => DateFormatter::date($today->format('Y-m-d'))])];
		for ($m = (int) $today->format('n') - 1; $m >= 1; $m--) {
			$end = new \DateTimeImmutable(sprintf('%04d-%02d-01', $this->year, $m))->modify('last day of this month')->format('Y-m-d');
			$options[$end] = (string) $this->translator->translate('ui.tax.header.month_end', ['date' => DateFormatter::date($end)]);
		}
		return $options;
	}


	/** @return array{code: string, label: string, formula: string, amount: string, parameters: list<string>} */
	private function step(BreakdownLineDto $line): array
	{
		$params = [];
		foreach ($line->operands as $name => $operand) {
			$params[$name] = match ($operand['kind']) {
				'money' => $this->money->format($operand['value'], 'CZK', MoneyFormatter::scaleOf($operand['value'])),
				'rate' => MoneyFormatter::percent($operand['value'], true),
				default => $operand['value'],
			};
		}
		$key = 'ui.tax.formula.' . $line->code;
		$formula = (string) $this->translator->translate($key, $params);
		return [
			'code' => $line->code,
			'label' => (string) $this->translator->translate('ui.tax.step.' . $line->code),
			'formula' => $formula === $key ? '' : $formula,
			'amount' => $line->amount,
			'parameters' => $line->parameters,
		];
	}


	/** @return array<string, LegalParameterDto> použité parametry výsledku podle klíče (tooltip legal_ref) */
	private function parametersByKey(TaxOverviewDto $overview): array
	{
		$byKey = [];
		foreach ([...($this->parameters->parameters ?? []), ...($overview->result->parameters ?? [])] as $parameter) {
			$byKey[$parameter->key] = $parameter;
		}
		return $byKey;
	}


	/** @return array<string, string> nápověda formuláře s limity roku z legislativních parametrů */
	private function hints(): array
	{
		$values = [];
		foreach ($this->parameters->parameters ?? [] as $p) {
			$values[$p->key] = $p;
		}
		$czk = fn(?string $amount): string => $amount === null ? '?' : $this->money->format($amount, 'CZK', 0);
		return [
			'mortgageInterest' => (string) $this->translator->translate('ui.tax.profile.mortgage_hint', [
				'limit' => $czk($values['deduction.mortgage']->fields['limit'] ?? null),
				'limitBefore2021' => $czk($values['deduction.mortgage']->fields['limit_before_2021'] ?? null),
			]),
			'retirementDps' => (string) $this->translator->translate('ui.tax.profile.dps_hint', [
				'threshold' => $czk($values['deduction.retirement_dps_threshold']->value ?? null),
			]),
			'retirementDipLife' => (string) $this->translator->translate('ui.tax.profile.dip_hint', [
				'limit' => $czk($values['deduction.retirement']->value ?? null),
			]),
		];
	}


	/**
	 * Informační parametry právnické osoby (nic se z nich nepočítá) s odkazem na zákon.
	 * @return list<array{code: string, label: string, value: string, legalRef: string}>
	 */
	private function entityInfo(): array
	{
		$p = [];
		foreach ($this->parameters->parameters ?? [] as $parameter) {
			$p[$parameter->key] = $parameter;
		}
		$czk = fn(?string $amount): string => $amount === null ? '?' : $this->money->format($amount, 'CZK', 0);
		$rate = static fn(?string $value): string => $value === null ? '?' : MoneyFormatter::percent($value, true);
		$rows = [
			'tax_rate' => ['corporate.tax_rate', static fn(LegalParameterDto $v): array => ['rate' => $rate($v->value)]],
			'dividend' => ['corporate.dividend_withholding_rate', static fn(LegalParameterDto $v): array => ['rate' => $rate($v->value)]],
			'advance' => ['corporate.advance', static fn(LegalParameterDto $v): array => [
				'none' => $czk($v->fields['none_up_to'] ?? null), 'semiannual' => $czk($v->fields['semiannual_up_to'] ?? null),
				'semiannualShare' => $rate($v->fields['semiannual_share'] ?? null), 'quarterlyShare' => $rate($v->fields['quarterly_share'] ?? null),
			]],
			'deadline' => ['corporate.return_deadline_months', static fn(LegalParameterDto $v): array => [
				'basic' => $v->fields['basic'] ?? '?', 'electronic' => $v->fields['electronic'] ?? '?', 'advisor' => $v->fields['advisor'] ?? '?',
			]],
			'accounting' => ['accounting.micro', static fn(LegalParameterDto $v): array => [
				'assets' => $czk($v->fields['assets'] ?? null), 'turnover' => $czk($v->fields['turnover'] ?? null), 'employees' => $v->fields['employees'] ?? '?',
			]],
		];
		$info = [];
		foreach ($rows as $code => [$key, $params]) {
			$value = $p[$key] ?? null;
			if ($value === null) {
				continue;
			}
			$info[] = [
				'code' => $code,
				'label' => (string) $this->translator->translate('ui.tax.entity.info.' . $code),
				'value' => (string) $this->translator->translate('ui.tax.entity.info.' . $code . '_value', $params($value)),
				'legalRef' => $value->legalRef,
			];
		}
		return $info;
	}


	/** „1234.00“ → „1234“, „1234.50“ → „1234,50“ (hodnota do pole formuláře) */
	private static function plain(string $amount): string
	{
		return str_replace('.', ',', MoneyFormatter::scaleOf($amount) === 0 ? explode('.', $amount)[0] : $amount);
	}
}
