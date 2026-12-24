<?php

declare(strict_types=1);

namespace App\Model\Mail;

use App\Model\Shared\NotFound;


interface MailRepository
{
	public function findSettings(int $companyId): ?MailSettings;


	public function findTemplate(int $companyId, MailTemplateType $type): ?MailTemplate;


	/** @return list<MailTemplate> */
	public function listTemplates(int $companyId): array;


	/** @return list<DocumentDelivery> od nejnovějšího */
	public function listDeliveries(int $documentId): array;


	/** počet e-mailů (pokusů o odeslání) firmy od daného času – limit automatického odesílání */
	public function countEmailsSince(int $companyId, \DateTimeImmutable $since): int;


	/** @throws NotFound záznam neexistuje nebo nepatří dokladu */
	public function getDelivery(int $documentId, int $id): DocumentDelivery;


	/**
	 * @param list<int> $documentIds
	 * @return array<int, int> documentId → počet úspěšných odeslání
	 */
	public function countSent(array $documentIds): array;


	public function add(MailSettings|MailTemplate|DocumentDelivery|MailFingerprint $entity): void;


	public function remove(MailTemplate|MailFingerprint $entity): void;


	/** Zamkne nastavení e-mailů firmy (SELECT … FOR UPDATE) do konce transakce – souběžná odeslání čekají. */
	public function lockSettings(int $companyId): void;


	/** poslední odeslání zprávy se stejným otiskem od $since, nebo null */
	public function lastFingerprint(int $companyId, string $fingerprint, \DateTimeImmutable $since): ?MailFingerprint;


	/** úklid otisků starších než $before */
	public function purgeFingerprints(\DateTimeImmutable $before): void;
}
