<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use Nette\Forms\Container;
use Nette\Forms\Form;


/**
 * Opakované sady polí formulářů. Popisky jsou klíče translátoru; volby pro šablonu @form.latte:
 * `col` (full | half | third), `section` (nadpis skupiny), `description` (nápověda), `primary` (hlavní tlačítko),
 * `ares` (u IČO tlačítko „Načíst z ARES“ – signál aresLookup! presenteru, assets/js/ares.ts).
 */
final class FormFactory
{
	public function addCompanyFields(Container $form, bool $withVat = true): void
	{
		$form->addText('name', 'ui.company.name')->setRequired('validation.required')->setMaxLength(255)
			->setOption('section', 'ui.company.section_identity');
		$form->addSelect('legalForm', 'ui.company.legal_form', [
			'individual' => 'ui.company.legal_form_individual',
			'legal_entity' => 'ui.company.legal_form_legal_entity',
		])->setOption('col', 'half')->setOption('description', 'ui.company.legal_form_hint');
		$form->addText('ico', 'ui.company.ico')->setMaxLength(8)->setOption('col', 'third')->setOption('ares', true)
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.ico', '\d{8}');
		$form->addText('dic', 'ui.company.dic')->setMaxLength(12)->setOption('col', 'third');
		$form->addText('street', 'ui.company.street')->setMaxLength(255)->setOption('section', 'ui.company.section_address');
		$form->addText('city', 'ui.company.city')->setMaxLength(255)->setOption('col', 'half');
		$form->addText('zip', 'ui.company.zip')->setMaxLength(20)->setOption('col', 'third');
		$form->addText('country', 'ui.company.country')->setDefaultValue('CZ')->setMaxLength(2)->setOption('col', 'third');
		$form->addTextArea('registryText', 'ui.company.registry_text', null, 2)
			->setDefaultValue(\App\Application\Company\CompanyInputs::DefaultRegistryText)
			->setOption('description', 'ui.company.registry_text_hint');
		$form->addEmail('email', 'ui.company.email')->setOption('col', 'half')->setOption('section', 'ui.company.section_contact');
		$form->addText('phone', 'ui.company.phone')->setMaxLength(50)->setOption('col', 'third');
		$form->addText('web', 'ui.company.web')->setMaxLength(255)->setOption('col', 'half');
		if ($withVat) {
			$form->addInteger('defaultDueDays', 'ui.company.default_due_days')->setDefaultValue(14)
				->addRule(Form::Range, 'validation.range', [0, 365])->setOption('col', 'third')
				->setOption('section', 'ui.company.section_defaults');
			$form->addTextArea('defaultNoteBefore', 'ui.company.default_note_before', null, 2);
			$form->addTextArea('defaultNoteFooter', 'ui.company.default_note_footer', null, 2);
		}
	}


	public function addContactFields(Container $form): void
	{
		$form->addText('name', 'ui.contact.name')->setRequired('validation.required')->setMaxLength(255);
		$form->addText('ico', 'ui.contact.ico')->setMaxLength(8)->setOption('col', 'third')->setOption('ares', true)
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.ico', '\d{8}');
		$form->addText('dic', 'ui.contact.dic')->setMaxLength(14)->setOption('col', 'third');
		$form->addText('street', 'ui.contact.street')->setMaxLength(255);
		$form->addText('city', 'ui.contact.city')->setMaxLength(255)->setOption('col', 'half');
		$form->addText('zip', 'ui.contact.zip')->setMaxLength(20)->setOption('col', 'third');
		$form->addText('country', 'ui.contact.country')->setDefaultValue('CZ')->setMaxLength(2)->setOption('col', 'third');
		$form->addEmail('email', 'ui.contact.email')->setOption('col', 'half');
		$form->addText('phone', 'ui.contact.phone')->setMaxLength(50)->setOption('col', 'half');
	}

}
