<?php

declare(strict_types=1);

namespace App\Application\Schema;

use App\Application\Shared\FieldError;
use App\Application\Shared\ValidationFailed;
use Nette\Schema\Message;
use Nette\Schema\Processor;
use Nette\Schema\ValidationException;


/** Validace a normalizace vstupu podle Shape – jedno místo pro UI, REST i MCP. */
final class InputValidator
{
	/**
	 * @param array<mixed> $input
	 * @return array<string, mixed>
	 * @throws ValidationFailed
	 */
	public static function validate(ObjectShape $shape, array $input): array
	{
		try {
			/** @var array<string, mixed> */
			return new Processor()->process($shape->toNette(), self::normalize($input));
		} catch (ValidationException $e) {
			throw new ValidationFailed(array_map(self::toFieldError(...), $e->getMessageObjects()));
		}
	}


	/**
	 * Ořezání mezer; prázdné řetězce a null se z objektů vynechají, takže platí výchozí hodnota
	 * (nepovinné pole) nebo chyba „povinné“ (povinné pole).
	 */
	private static function normalize(mixed $value): mixed
	{
		if (is_array($value)) {
			$value = array_map(self::normalize(...), $value);
			return array_is_list($value) ? $value : array_filter($value, static fn($v): bool => $v !== null);
		}
		if (is_string($value)) {
			$value = trim($value);
			return $value === '' ? null : $value;
		}
		return $value;
	}


	private static function toFieldError(Message $message): FieldError
	{
		$code = match ($message->code) {
			Message::MissingItem => 'required',
			Message::UnexpectedItem => 'unexpected',
			Message::PatternMismatch => 'pattern',
			Message::ValueOutOfRange, Message::LengthOutOfRange => 'range',
			Message::TypeMismatch => array_key_exists('value', $message->variables) && $message->variables['value'] === null ? 'required' : 'type',
			Message::FailedAssertion => (string) ($message->variables['assertion'] ?? 'invalid'),
			default => 'invalid',
		};
		$params = [];
		foreach (['expected', 'value'] as $key) {
			if (isset($message->variables[$key]) && is_scalar($message->variables[$key])) {
				$params[$key] = (string) $message->variables[$key];
			}
		}
		return new FieldError(implode('.', $message->path), $code, $params);
	}
}
