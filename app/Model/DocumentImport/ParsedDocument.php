<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;

use Brick\Math\BigDecimal;


/**
 * Doklad z parseru – nezávislý na formátu i směru (vydaná / přijatá faktura). Částky v měně dokladu:
 * subtotal (bez DPH) + vatTotal + rounding − deposits = payable.
 */
final readonly class ParsedDocument
{
	/** @param list<ParsedLine> $lines */
	public function __construct(
		public string $format,
		public ParsedDocumentKind $kind,
		public string $number,
		public \DateTimeImmutable $issueDate,
		public ?\DateTimeImmutable $taxableSupplyDate,
		public string $currency,
		public bool $vatApplicable,
		public ParsedParty $supplier,
		public ParsedParty $customer,
		public array $lines,
		public BigDecimal $subtotal,
		public BigDecimal $vatTotal,
		public BigDecimal $rounding,
		public BigDecimal $deposits,
		public BigDecimal $payable,
		public ParsedPayment $payment,
		public string $note = '',
		/** identifikátor dokladu ve zdrojovém systému (ISDOC UUID) */
		public ?string $externalId = null,
	) {
	}
}
