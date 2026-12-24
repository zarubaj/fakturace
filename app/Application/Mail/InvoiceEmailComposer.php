<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\InvoiceDto;
use App\Model\Document\Document;
use App\Model\Mail\MailTemplateType;


/** Výchozí šablona podle stavu dokladu, povolené šablony a příjemci (fakturační e-maily kontaktu). */
final class InvoiceEmailComposer
{
	public static function defaultTemplate(InvoiceDto $invoice): MailTemplateType
	{
		if ($invoice->isProforma()) {
			return match (true) {
				$invoice->status === 'cancelled' => MailTemplateType::ProformaCancelled,
				$invoice->overdue => MailTemplateType::ProformaReminder,
				default => MailTemplateType::ProformaIssued,
			};
		}
		if ($invoice->isCorrection()) {
			return $invoice->status === 'cancelled' ? MailTemplateType::InvoiceCancelled : MailTemplateType::CorrectionIssued;
		}
		return match (true) {
			$invoice->status === 'cancelled' => MailTemplateType::InvoiceCancelled,
			$invoice->isFromProforma() && in_array($invoice->paymentStatus, ['paid', 'overpaid'], true) => MailTemplateType::InvoiceFromProforma,
			in_array($invoice->paymentStatus, ['paid', 'overpaid'], true) => MailTemplateType::InvoicePaid,
			$invoice->overdue => MailTemplateType::PaymentReminder,
			default => MailTemplateType::InvoiceIssued,
		};
	}


	/** @return list<MailTemplateType> šablony podle typu a stavu dokladu (výzva má vlastní) */
	public static function allowedTemplates(Document $document): array
	{
		return array_values(array_filter(MailTemplateType::cases(), static fn(MailTemplateType $t) => self::isAllowed($t, $document)));
	}


	public static function isAllowed(MailTemplateType $type, Document $document): bool
	{
		return $type->allowedFor($document->getStatus(), $document->getType(), $document->getSourceProforma() !== null);
	}


	/**
	 * Příjemci: fakturační e-maily kontaktu, jinak e-mail kontaktu, bez kontaktu e-mail ze snapshotu odběratele.
	 * @return list<string>
	 */
	public static function recipients(Document $document): array
	{
		$contact = $document->getContact();
		if ($contact !== null && $contact->recipientEmails() !== []) {
			return $contact->recipientEmails();
		}
		$email = $document->getCustomer()->email;
		return $email === null || $email === '' ? [] : [$email];
	}
}
