<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Shared\DomainError;


/** Změna obsahu dokladu, který to nedovoluje: není koncept, nebo je zamčený či stornovaný (adaptéry → 409). */
final class DocumentNotEditable extends DomainError
{
	public static function notDraft(DocumentStatus $status): self
	{
		return new self('document.not_editable', ['status' => $status->value]);
	}


	public static function locked(DocumentStatus $status): self
	{
		return new self('invoice.edit.locked', ['status' => $status->value]);
	}
}
