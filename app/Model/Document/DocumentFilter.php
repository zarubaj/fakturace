<?php

declare(strict_types=1);

namespace App\Model\Document;


final readonly class DocumentFilter
{
	public function __construct(
		public ?DocumentStatus $status = null,
		public ?PaymentStatus $paymentStatus = null,
		public ?int $year = null,
		public ?string $query = null,
		/** jen po splatnosti k datu */
		public ?\DateTimeImmutable $overdueAt = null,
		/** true = jen odeslané, false = jen neodeslané vystavené (koncepty a storna se nehodnotí) */
		public ?bool $sent = null,
		public DocumentDirection $direction = DocumentDirection::Issued,
		/** @var list<DocumentType> prázdné = všechny typy (přijaté: faktura i účtenka) */
		public array $types = [DocumentType::Invoice],
		public ?int $categoryId = null,
		public ?int $contactId = null,
		/** výzvy: true = jen vyřízené fakturou, false = jen nevyřízené */
		public ?bool $settled = null,
		/** doklady vystavené ze šablony pravidelného dokladu */
		public ?int $recurringDocumentId = null,
		/** jen doklady v režimu DPH */
		public ?VatMode $vatMode = null,
	) {
	}
}
