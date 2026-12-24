<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Model\Document\DocumentType;


/**
 * Druh vydaného dokladu, se kterým služba faktur pracuje (vstup z UI, REST, MCP – adaptéry nesmí znát entity).
 * Výchozí je faktura: výzvu k úhradě služba načte jen tehdy, když o ni výslovně požádá (ADR 0008).
 */
enum IssuedDocumentKind: string
{
	case Invoice = 'invoice';
	/** výzva k úhradě – není účetní ani daňový doklad */
	case PaymentRequest = 'proforma';
	/** opravný daňový doklad k faktuře plátce */
	case Correction = 'correction';


	public function documentType(): DocumentType
	{
		return match ($this) {
			self::Invoice => DocumentType::Invoice,
			self::PaymentRequest => DocumentType::Proforma,
			self::Correction => DocumentType::Correction,
		};
	}
}
