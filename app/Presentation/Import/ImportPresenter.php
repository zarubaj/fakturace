<?php

declare(strict_types=1);

namespace App\Presentation\Import;

use App\Application\DocumentImport\DocumentImportResultDto;
use App\Application\DocumentImport\ImportDocumentsHandler;
use App\Application\DocumentImport\ImportedDocumentDto;
use App\Application\DocumentImport\ListDocumentImportsQuery;
use App\Application\Shared\ValidationFailed;
use App\Presentation\UI\SecuredPresenter;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;


/**
 * Migrace dat: jednorázový import vydaných faktur z jiného systému (ISDOC). Není v hlavním menu – odkaz je
 * v nastavení a u prázdného seznamu faktur. Postup: nahrát soubory → Zkontrolovat (náhled) → Importovat.
 * Formulář se odesílá AJAXem a překresluje jen výsledek, takže vybrané soubory zůstanou pro import.
 */
final class ImportPresenter extends SecuredPresenter
{
	private ?DocumentImportResultDto $result = null;


	public function __construct(
		private readonly ImportDocumentsHandler $importDocuments,
		private readonly ListDocumentImportsQuery $imports,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$this->template->result = $this->result;
		$this->template->imports = $this->imports->handle($this->tenant(), 50);
		$this->template->formats = $this->imports->formats();
	}


	protected function createComponentImportForm(): Form
	{
		$form = $this->createForm();
		$upload = $form->addMultiUpload('files', 'ui.import.form.files');
		$upload->setRequired('validation.required')
			->setOption('description', 'ui.import.form.files_hint')
			->setHtmlAttribute('accept', '.isdoc,.isdocx,.zip,.xml');
		$formats = [];
		foreach ($this->imports->formats() as $format) {
			$formats[$format] = 'ui.import.format.' . $format;
		}
		$form->addSelect('direction', 'ui.import.form.direction', [
			'issued' => 'ui.import.direction.issued',
			'received' => 'ui.import.direction.received',
		])->setDefaultValue($this->getParameter('direction') === 'received' ? 'received' : 'issued')->setOption('col', 'half')
			->setOption('description', 'ui.import.form.direction_hint');
		$form->addSelect('format', 'ui.import.form.format', $formats)
			->setPrompt('ui.import.form.format_auto')->setOption('col', 'half');
		$form->addCheckbox('createContacts', 'ui.import.form.create_contacts')->setDefaultValue(true);
		$form->addSubmit('check', 'ui.import.form.check');
		$form->addSubmit('send', 'ui.import.form.submit')
			->setHtmlAttribute('data-confirm', $this->translator->translate('ui.import.form.confirm'));
		$this->redrawOnError($form, 'importFormArea');
		$form->onSuccess[] = function (Form $form, array $values) use ($upload): void {
			$files = [];
			foreach ($values['files'] as $file) {
				\assert($file instanceof FileUpload);
				if (!$file->isOk()) {
					$upload->addError($this->translator->translate('ui.import.form.upload_failed', ['file' => $file->getUntrustedName()]));
					return;
				}
				$files[] = ['filename' => $file->getUntrustedName(), 'content' => base64_encode((string) $file->getContents())];
			}
			$check = $form->isSubmitted() === $form['check'];
			try {
				$this->result = $this->importDocuments->handle($this->tenant(), [
					'files' => $files,
					'format' => $values['format'],
					'direction' => $values['direction'],
					'createContacts' => (bool) $values['createContacts'],
					'dryRun' => $check,
				]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form, fieldMap: self::fileFields($e));
				return;
			}
			if (!$check) {
				$this->flash($this->result->importedCount > 0 ? 'ui.import.flash.imported' : 'ui.import.flash.nothing_imported',
					$this->result->importedCount > 0 ? 'success' : 'info', [
						'imported' => $this->result->importedCount,
						'duplicates' => $this->result->duplicateCount,
						'failed' => $this->result->failedCount,
					]);
				$this->redrawControl('history');
			}
			$this->redrawControl('result');
		};
		return $form;
	}


	/** @return array<string, string> chyby souborů (files.N.content) patří k poli files */
	private static function fileFields(ValidationFailed $e): array
	{
		$map = [];
		foreach ($e->errors as $error) {
			if (str_starts_with($error->field, 'files')) {
				$map[$error->field] = 'files';
			}
		}
		return $map;
	}


	/** stav dokladu → třída štítku */
	public static function badge(string $status): string
	{
		return match ($status) {
			ImportedDocumentDto::Ready => 'badge-unpaid',
			ImportedDocumentDto::Imported => 'badge-paid',
			ImportedDocumentDto::Duplicate => 'badge-draft',
			default => 'badge-overdue',
		};
	}
}
