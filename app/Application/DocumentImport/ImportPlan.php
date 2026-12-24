<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Model\Company\BankAccount;
use App\Model\Company\PaymentMethod;
use App\Model\Contact\Contact;
use App\Model\Contact\ContactData;
use App\Model\Document\ItemData;
use App\Model\DocumentImport\ParsedDocument;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Shared\Rounding;
use Brick\Money\Money;


/** @internal zkontrolovaný doklad připravený k uložení (výsledek ImportDocumentsHandler::plan) */
final readonly class ImportPlan
{
	/** @param list<ItemData> $items */
	public function __construct(
		public SourceDocument $source,
		public ParsedDocument $document,
		public string $number,
		public string $variableSymbol,
		public \DateTimeImmutable $dueDate,
		public array $items,
		public Rounding $rounding,
		public Money $total,
		/** odběratel nalezený v kontaktech */
		public ?Contact $contact,
		/** kontakt k založení (nenalezen a createContacts) */
		public ?ContactData $newContact,
		/** klíč nového kontaktu v dávce (IČO, jinak název) – více faktur jednomu odběrateli = jeden kontakt */
		public ?string $newContactKey,
		public ?NumberSeries $numberSeries,
		public ?PaymentMethod $paymentMethod,
		public ?BankAccount $bankAccount,
	) {
	}
}
