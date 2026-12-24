<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Shared\Dto;


/** Výsledek importu jednoho dokladu (nebo souboru, který nejde přečíst). */
final readonly class ImportedDocumentDto extends Dto
{
	public const string Ready = 'ready';
	public const string Imported = 'imported';
	public const string Duplicate = 'duplicate';
	public const string Error = 'error';

	/** @param array<string, string|int> $errorParams */
	public function __construct(
		public string $filename,
		/** ready (náhled – lze importovat) | imported | duplicate (číslo už firma má) | error */
		public string $status,
		public ?string $number = null,
		public ?string $issueDate = null,
		public ?string $dueDate = null,
		public ?string $customerName = null,
		public ?string $customerIco = null,
		public ?string $total = null,
		public ?string $currency = null,
		/** existing = odběratel nalezen v kontaktech, new = kontakt se založí, null = bez kontaktu */
		public ?string $contact = null,
		/** řada, na kterou číslo navazuje (čítač se posune) */
		public ?string $numberSeriesName = null,
		public ?int $documentId = null,
		/** kód chyby pro překlad (errors.*), parametry v errorParams */
		public ?string $errorCode = null,
		public array $errorParams = [],
	) {
	}


	public function withStatus(string $status, ?int $documentId = null): self
	{
		return new self(
			$this->filename, $status, $this->number, $this->issueDate, $this->dueDate, $this->customerName, $this->customerIco,
			$this->total, $this->currency, $this->contact, $this->numberSeriesName, $documentId, $this->errorCode, $this->errorParams,
		);
	}
}
