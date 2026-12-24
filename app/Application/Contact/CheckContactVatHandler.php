<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Contact\ContactRepository;
use App\Model\Shared\DomainError;


/** „Ověřit v registru plátců DPH“ u kontaktu – plátce a nespolehlivost; DIČ musí být české. */
final class CheckContactVatHandler
{
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly Transaction $transaction,
		private readonly ContactVatCheck $check,
	) {
	}


	/** @throws DomainError contact.vat_check_dic | vat_registry.unavailable */
	public function handle(TenantContext $ctx, int $id): ContactDto
	{
		$ctx->requireScope('contacts:write');
		return $this->transaction->run(function () use ($ctx, $id): ContactDto {
			$contact = $this->contacts->get($ctx->accountId, $id);
			if (!preg_match('~^CZ\d{8,10}$~D', strtoupper(str_replace(' ', '', (string) $contact->getDic())))) {
				throw new DomainError('contact.vat_check_dic');
			}
			if (!$this->check->check($ctx, $contact)) {
				throw new DomainError('vat_registry.unavailable');
			}
			$this->transaction->flush();
			return ContactDto::from($contact);
		});
	}
}
