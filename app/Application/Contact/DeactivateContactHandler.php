<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Contact\ContactRepository;


/** Deaktivace (a znovuaktivace) kontaktu – kontakty se nemažou, doklady na ně odkazují. */
final class DeactivateContactHandler
{
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx, int $id, bool $active = false): ContactDto
	{
		$ctx->requireScope('contacts:write');
		return $this->transaction->run(function () use ($ctx, $id, $active): ContactDto {
			$contact = $this->contacts->get($ctx->accountId, $id);
			$active ? $contact->activate() : $contact->deactivate();
			$this->audit->record($ctx, $active ? 'contact.activated' : 'contact.deactivated', 'contact', $id);
			return ContactDto::from($contact);
		});
	}
}
