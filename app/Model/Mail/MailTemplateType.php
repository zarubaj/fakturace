<?php

declare(strict_types=1);

namespace App\Model\Mail;

use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;


/** Typ e-mailu k dokladu; nový typ = nový case + výchozí text v MailTemplateDefaults. */
enum MailTemplateType: string
{
	case InvoiceIssued = 'invoice_issued';
	case InvoicePaid = 'invoice_paid';
	case PaymentReminder = 'payment_reminder';
	case InvoiceCancelled = 'invoice_cancelled';
	/** výzva k úhradě */
	case ProformaIssued = 'proforma_issued';
	case ProformaReminder = 'proforma_reminder';
	case ProformaCancelled = 'proforma_cancelled';
	/** faktura vystavená k uhrazené výzvě: poděkování za úhradu, doklad v příloze */
	case InvoiceFromProforma = 'invoice_from_proforma';
	/** opravný daňový doklad k faktuře */
	case CorrectionIssued = 'correction_issued';


	/** @return list<string> hodnoty pro ENUM sloupce a JSON Schema */
	public static function values(): array
	{
		return array_map(static fn(self $t): string => $t->value, self::cases());
	}


	/** šablona patří výzvě k úhradě (jinak faktuře) */
	public function isProforma(): bool
	{
		return in_array($this, [self::ProformaIssued, self::ProformaReminder, self::ProformaCancelled], true);
	}


	/**
	 * Šablony podle typu a stavu dokladu: storna/zrušení jen ke stornovanému, ostatní k vystavenému; výzva má vlastní
	 * šablony, „faktura z výzvy“ jen faktura vzniklá z výzvy; opravný doklad jen svou šablonu (stornovaný koncept storno).
	 */
	public function allowedFor(DocumentStatus $status, DocumentType $type = DocumentType::Invoice, bool $fromProforma = false): bool
	{
		if ($type === DocumentType::Correction) {
			return ($this === self::CorrectionIssued && $status === DocumentStatus::Issued)
				|| ($this === self::InvoiceCancelled && $status === DocumentStatus::Cancelled);
		}
		if ($this === self::CorrectionIssued) {
			return false;
		}
		if ($this->isProforma() !== ($type === DocumentType::Proforma)) {
			return false;
		}
		if ($this === self::InvoiceFromProforma && !$fromProforma) {
			return false;
		}
		$cancel = $this === self::InvoiceCancelled || $this === self::ProformaCancelled;
		return $cancel ? $status === DocumentStatus::Cancelled : $status === DocumentStatus::Issued;
	}
}
