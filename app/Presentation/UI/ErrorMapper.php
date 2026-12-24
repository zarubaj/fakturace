<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use App\Application\Shared\FieldError;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use Nette\Forms\Container;
use Nette\Forms\Control;
use Nette\Forms\Form;
use Nette\Localization\Translator;


/**
 * Chyby služeb → texty z translátoru: kód s tečkou = `errors.<kód>`, jinak obecná `validation.<kód>`.
 * Chyby polí (ValidationFailed) se přiřadí ovládacím prvkům formuláře podle cesty (items.0.quantity).
 */
final class ErrorMapper
{
	public function __construct(
		private readonly Translator $translator,
	) {
	}


	/** @param array<string, string|int> $params */
	public function message(string $code, array $params = []): string
	{
		$key = str_contains($code, '.') ? 'errors.' . $code : 'validation.' . $code;
		$text = (string) $this->translator->translate($key, $params);
		return $text === $key ? (string) $this->translator->translate('errors.unknown', ['code' => $code]) : $text;
	}


	public function domain(DomainError $e): string
	{
		return $this->message($e->errorCode, $e->params);
	}


	/**
	 * @param string $stripPrefix prefix cesty ve vstupu služby, který formulář nemá (např. `company.`)
	 * @param array<string, string> $fieldMap přejmenování polí: cesta služby → cesta ve formuláři
	 */
	public function applyToForm(ValidationFailed $e, Form $form, string $stripPrefix = '', array $fieldMap = []): void
	{
		foreach ($e->errors as $error) {
			$path = $stripPrefix !== '' && str_starts_with($error->field, $stripPrefix) ? substr($error->field, strlen($stripPrefix)) : $error->field;
			$control = $this->findControl($form, $fieldMap[$path] ?? $path);
			$message = $this->fieldMessage($error);
			$control instanceof \Nette\Forms\Controls\BaseControl ? $control->addError($message, false) : $form->addError($message, false);
		}
	}


	public function fieldMessage(FieldError $error): string
	{
		return $this->message($error->code, $error->params);
	}


	private function findControl(Container $container, string $path): ?Control
	{
		$current = $container;
		foreach (explode('.', $path) as $part) {
			if (!$current instanceof Container) {
				return null;
			}
			$component = $current->getComponent($part, false);
			if ($component === null) {
				return null;
			}
			$current = $component;
		}
		return $current instanceof Control ? $current : null;
	}
}
