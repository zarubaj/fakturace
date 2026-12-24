<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Application\Mail\MailSendFailed;
use App\Application\Shared\Forbidden;
use App\Application\Shared\ValidationFailed;
use App\Model\Document\DocumentNotEditable;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Presentation\UI\ErrorMapper;


/**
 * Výjimky služeb → RFC 9457 problem details: validace 422, oprávnění 403, nenalezeno (i mimo tenant) 404,
 * doménové konflikty 409 (např. změna zamčeného dokladu), odmítnutí SMTP 502. Texty z translátoru, kódy stabilní.
 */
final class ProblemMapper
{
	public function __construct(
		private readonly ErrorMapper $errors,
	) {
	}


	/** @return array{status: int, problem: array<string, mixed>}|null null = neočekávaná chyba (500) */
	public function map(\Throwable $e): ?array
	{
		if (!$e instanceof DomainError) {
			return null;
		}
		[$status, $type] = match (true) {
			$e instanceof ValidationFailed => [422, 'validation'],
			$e instanceof Forbidden => [403, 'forbidden'],
			$e instanceof NotFound => [404, 'not-found'],
			$e instanceof DocumentNotEditable => [409, 'document-not-editable'],
			$e instanceof MailSendFailed => [502, 'mail-send-failed'],
			default => [409, 'conflict'],
		};
		$problem = [
			'type' => 'https://fakturace.app/problems/' . $type,
			'title' => $this->errors->message($e->errorCode, $e->params),
			'status' => $status,
			'code' => $e->errorCode,
			'detail' => $this->errors->domain($e),
		];
		if ($e instanceof ValidationFailed) {
			$problem['errors'] = array_map(fn($error) => [
				'field' => $error->field,
				'code' => $error->code,
				'message' => $this->errors->fieldMessage($error),
			], $e->errors);
		}
		return ['status' => $status, 'problem' => $problem];
	}


	/** @return array{status: int, problem: array<string, mixed>} */
	public static function simple(int $status, string $type, string $title, string $detail = ''): array
	{
		return ['status' => $status, 'problem' => array_filter([
			'type' => 'https://fakturace.app/problems/' . $type,
			'title' => $title,
			'status' => $status,
			'detail' => $detail,
		], static fn($v) => $v !== '')];
	}
}
