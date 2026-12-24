<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Registry\VatPayerRegistry;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Model\Contact\Contact;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Ověření kontaktu s českým DIČ v Registru plátců DPH: plátce a nespolehlivý
 * plátce. Nedostupný registr nic neblokuje (vrací false). Audit jen při nálezu nespolehlivého plátce.
 */
final class ContactVatCheck
{
	public function __construct(
		private readonly VatPayerRegistry $registry,
		private readonly Clock $clock,
		private readonly AuditLog $audit,
	) {
	}


	/** @return bool true = ověřeno (registr odpověděl) */
	public function check(TenantContext $ctx, Contact $contact): bool
	{
		$dic = strtoupper(str_replace(' ', '', (string) $contact->getDic()));
		if (!preg_match('~^CZ\d{8,10}$~D', $dic)) {
			return false;
		}
		try {
			$subject = $this->registry->findByDic($dic);
		} catch (DomainError) {
			return false;
		}
		$contact->applyVatRegistryCheck($subject->isPayer(), $subject->unreliable, $this->clock->now());
		if ($subject->unreliable) {
			$this->audit->record($ctx, 'vat_registry.checked', 'contact', $contact->getId(), ['dic' => $dic, 'unreliable' => true, 'since' => $subject->unreliableSince]);
		}
		return true;
	}
}
