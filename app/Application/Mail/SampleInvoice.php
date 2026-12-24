<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\InvoiceDto;
use App\Application\Invoice\InvoiceItemDto;
use App\Application\Invoice\PartyDto;
use App\Application\Invoice\SupplierDto;
use App\Application\Shared\Formats;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;


/** Ukázková faktura pro náhled šablony u firmy bez vystavených faktur. */
final class SampleInvoice
{
	public static function create(CompanyRepository $companies, Company $company, \DateTimeImmutable $today): InvoiceDto
	{
		$companyId = $company->getId();
		$address = $company->getAddress();
		$accounts = $companies->listBankAccounts($companyId, onlyActive: true);
		$bank = array_values(array_filter($accounts, static fn($a) => $a->isDefault()))[0] ?? $accounts[0] ?? null;
		$issue = $today->modify('-20 days');
		$due = $today->modify('-6 days');
		return new InvoiceDto(
			id: 0,
			companyId: $companyId,
			type: 'invoice',
			status: 'issued',
			paymentStatus: 'unpaid',
			overdue: true,
			number: $issue->format('y') . '11000001',
			variableSymbol: $issue->format('y') . '11000001',
			constantSymbol: null,
			specificSymbol: null,
			contactId: null,
			numberSeriesId: null,
			issueDate: (string) Formats::date($issue),
			taxableSupplyDate: (string) Formats::date($issue),
			dueDate: (string) Formats::date($due),
			periodFrom: null,
			periodTo: null,
			currency: $company->getDefaultCurrency(),
			exchangeRate: '1',
			language: 'cs',
			paymentMethodId: null,
			paymentMethodCode: 'transfer',
			paymentMethodLabel: 'Převodem',
			showBankDetails: true,
			showQr: true,
			bankAccountId: $bank?->getId(),
			rounding: 'none',
			vatMode: 'none',
			subtotal: '12600.00',
			vatTotal: '0.00',
			roundingAdjustment: '0.00',
			total: '12600.00',
			nativeTotal: '12600.00',
			paidAmount: '0.00',
			remainingAmount: '12600.00',
			supplier: new SupplierDto(
				new PartyDto($company->getName(), $company->getIco(), $company->vatRegistrationAt($issue)?->getDic() ?? $company->getDic(), $address->street, $address->city, $address->zip, $address->country, $company->getEmail()),
				$company->getRegistryText(),
				$company->vatStatusAt($issue)->isPayer(),
				$company->getPhone(),
				$bank?->getAccountNumber(),
				$bank?->getBankCode(),
				$bank?->getIban(),
				$bank?->getBic(),
				$company->vatStatusAt($issue)->value,
			),
			customer: new PartyDto('Ukázkový odběratel s.r.o.', '12345678', null, 'Dlouhá 1', 'Praha', '110 00', 'CZ', 'fakturace@odberatel.example'),
			noteBefore: '',
			noteFooter: '',
			internalNote: '',
			tags: [],
			categoryId: null,
			categoryName: null,
			contentHash: null,
			pdfFileId: null,
			pdfTemplateVersion: null,
			issuedAt: Formats::dateTime($issue),
			cancelledAt: null,
			cancelledReason: 'Chybná částka, nahrazeno novou fakturou.',
			createdAt: (string) Formats::dateTime($issue),
			updatedAt: (string) Formats::dateTime($issue),
			importId: null,
			importFormat: null,
			sourceFilename: null,
			sentAt: null,
			lockedAt: null,
			locked: false,
			items: [
				new InvoiceItemDto(1, 'Vývoj webové aplikace', '10', 'h', '1200.00', null, '12000.00', null, '12000.00'),
				new InvoiceItemDto(2, 'Správa serveru', '1', 'měs.', '600.00', null, '600.00', null, '600.00'),
			],
			payments: [],
		);
	}
}
