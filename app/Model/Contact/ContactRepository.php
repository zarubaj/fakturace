<?php

declare(strict_types=1);

namespace App\Model\Contact;

use App\Model\Shared\NotFound;


interface ContactRepository
{
	/** @throws NotFound kontakt neexistuje nebo nepatří účtu */
	public function get(int $accountId, int $id): Contact;


	/**
	 * @return array{items: list<Contact>, total: int}
	 */
	public function list(int $accountId, ?string $query, ?bool $active, int $page, int $limit): array;


	/** Kontakt účtu podle IČO, bez IČO podle přesného názvu (import dokladů); přednost má aktivní. */
	public function findByIcoOrName(int $accountId, ?string $ico, string $name): ?Contact;


	/** @return list<Contact> kontakty účtu s daným bankovním účtem (číslo + kód banky, nebo IBAN) */
	public function findByBankAccount(int $accountId, ?string $accountNumber, ?string $bankCode, ?string $iban = null): array;


	public function add(Contact $contact): void;
}
