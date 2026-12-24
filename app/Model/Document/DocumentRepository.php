<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Payment\Payment;
use App\Model\Shared\NotFound;
use Brick\Money\Money;


interface DocumentRepository
{
	/**
	 * Vydaný doklad má výchozí typ faktura: služby faktur výzvu k úhradě nevidí, výzvu načte jen služba, která o ni
	 * výslovně požádá ($type = Proforma, ADR 0008). U přijatých dokladů se typ bez $type nefiltruje (faktura i účtenka).
	 * @throws NotFound doklad neexistuje, nepatří firmě, má jiný směr (vydané služby nevidí přijaté a naopak) nebo typ
	 */
	public function get(int $companyId, int $id, DocumentDirection $direction = DocumentDirection::Issued, ?DocumentType $type = null): Document;


	/** uloží rozpracované změny a znovu načte doklad se zámkem řádku do konce transakce (SELECT … FOR UPDATE) – faktura z výzvy jen jednou */
	public function lock(Document $document): void;


	/** @return list<int> id vystavených neodeslaných faktur vzniklých z výzvy k úhradě (čekají na automatické odeslání) */
	public function listUnsentFromProforma(int $companyId, int $limit): array;


	/** @return list<Document> uhrazené výzvy k úhradě, ke kterým ještě není faktura (upozornění na přehledu) */
	public function listAwaitingInvoice(int $companyId): array;


	/**
	 * Koncepty první (podle vytvoření), pak vystavené od nejnovějších.
	 * @return array{items: list<Document>, total: int}
	 */
	public function list(int $companyId, DocumentFilter $filter, int $page, int $limit): array;


	/** @throws NotFound */
	public function getPayment(int $companyId, int $paymentId): Payment;


	/** @return array{issued: Money, unpaid: Money, overdue: Money, unsent: int} součty pro přehled v měně firmy a počet neodeslaných vystavených */
	public function stats(int $companyId, string $currency, int $year, \DateTimeImmutable $today): array;


	/**
	 * Vystavené nestornované faktury s nedoplatkem (unpaid, partially_paid) v měně – kandidáti párování plateb.
	 * @param string|null $variableSymbol jen se shodným VS (bez ohledu na úvodní nuly)
	 * @param DocumentType|null $type jen doklady typu; bez typu všechny kromě opravných dokladů (ty se nehradí, ale vrací)
	 * @return list<Document> od nejstarší splatnosti
	 */
	public function listOpen(int $companyId, string $currency, ?string $variableSymbol = null, int $limit = 200, DocumentDirection $direction = DocumentDirection::Issued, ?DocumentType $type = null): array;


	/**
	 * otevřené (neuhrazené) doklady daného směru se shodným VS v libovolné měně (bez opravných dokladů)
	 * @return list<Document>
	 */
	public function listOpenByVariableSymbol(int $companyId, string $variableSymbol, DocumentDirection $direction): array;


	/** @return list<int> id vystavených dokladů (pro pdf:regenerate) */
	public function issuedIds(?int $companyId = null): array;


	/**
	 * Vystavené faktury a opravné daňové doklady firmy (i stornované, bez smazaných) s rozhodným dnem DPH
	 * (DUZP, jinak datum vystavení) a snapshotem plátcovství – kontrola kolize registrace k DPH s doklady.
	 * @return list<array{id: int, number: string, date: \DateTimeImmutable, vatPayer: bool}>
	 */
	public function issuedVatSnapshots(int $companyId, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array;


	/** @return list<Document> opravné daňové doklady k faktuře (bez smazaných), od nejstaršího */
	public function listCorrections(int $companyId, int $originalId): array;


	/** @throws NotFound bez kontroly tenantu – jen pro CLI */
	public function getById(int $id): Document;


	/**
	 * @param list<int> $documentIds
	 * @return array<int, int> id dokladu => počet příloh
	 */
	public function attachmentCounts(array $documentIds): array;


	public function add(Document|Payment $entity): void;


	public function remove(Document|Payment $entity): void;
}
