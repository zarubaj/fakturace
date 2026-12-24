<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Application\Bank\AssignBankTransactionHandler;
use App\Application\Bank\BankInputs;
use App\Application\Bank\BankStatementImportDto;
use App\Application\Bank\BankTransactionDetailDto;
use App\Application\Bank\BankTransactionDto;
use App\Application\Bank\GetBankTransactionQuery;
use App\Application\Bank\IgnoreBankTransactionHandler;
use App\Application\Bank\ImportBankStatementHandler;
use App\Application\Bank\ImportResultDto;
use App\Application\Bank\SaveBankSettingsHandler;
use App\Application\Bank\CategorizeBankTransactionHandler;
use App\Application\Bank\PaymentRuleDto;
use App\Application\Bank\PaymentRuleResultDto;
use App\Application\Bank\PaymentRulesHandler;
use App\Application\Bank\ListBankStatementImportsQuery;
use App\Application\Bank\ListBankTransactionsQuery;
use App\Application\Bank\MatchBankTransactionsHandler;
use App\Application\Bank\MatchResultDto;
use App\Application\Bank\UnassignBankTransactionHandler;
use App\Application\Company\BankAccountDto;
use App\Application\Company\CompanyDto;
use App\Application\Company\CompanyInputs;
use App\Application\Company\CompanyLogoHandler;
use App\Application\Company\CompanySummaryDto;
use App\Application\Company\CreateCompanyHandler;
use App\Application\Company\DeleteUnitHandler;
use App\Application\Company\GetCompanySettingsQuery;
use App\Application\Company\ListBankAccountsQuery;
use App\Application\Company\ListCompaniesQuery;
use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Company\PaymentMethodDto;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Company\SavePaymentMethodHandler;
use App\Application\Company\SaveUnitHandler;
use App\Application\Company\UnitDto;
use App\Application\Company\UpdateCompanySettingsHandler;
use App\Application\Contact\ContactDto;
use App\Application\Contact\ContactInputs;
use App\Application\Contact\DeactivateContactHandler;
use App\Application\Contact\ListContactsQuery;
use App\Application\Contact\SaveContactHandler;
use App\Application\Finance\CashJournalDto;
use App\Application\Finance\CashJournalQuery;
use App\Application\Finance\CategoryDto;
use App\Application\Finance\IncomeExpenseStatsDto;
use App\Application\Finance\IncomeExpenseStatsQuery;
use App\Application\Finance\DeleteCategoryHandler;
use App\Application\Finance\FinanceInputs;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Finance\SaveCategoryHandler;
use App\Application\Finance\SaveCategoryDefaultsHandler;
use App\Application\Expense\CancelReceivedDocumentHandler;
use App\Application\Expense\CreateReceivedFromTransactionHandler;
use App\Application\Expense\DeleteReceivedDocumentHandler;
use App\Application\Expense\DocumentAttachmentsHandler;
use App\Application\Expense\GetReceivedDocumentQuery;
use App\Application\Expense\ListReceivedDocumentsQuery;
use App\Application\Expense\ReceivedDocumentDto;
use App\Application\Expense\ReceivedInputs;
use App\Application\Expense\ReceivedListItemDto;
use App\Application\Expense\RecordReceivedDocumentHandler;
use App\Application\Expense\RecordReceivedPaymentHandler;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\DocumentImport\DocumentImportDto;
use App\Application\DocumentImport\DocumentImportResultDto;
use App\Application\DocumentImport\ImportDocumentsHandler;
use App\Application\DocumentImport\ImportInputs;
use App\Application\DocumentImport\ListDocumentImportsQuery;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\CreateInvoiceDraftHandler;
use App\Application\Invoice\DeleteInvoiceHandler;
use App\Application\Invoice\DeletePaymentHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\GetInvoiceSourceQuery;
use App\Application\Invoice\InvoiceDto;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\IssueInvoiceFromProformaHandler;
use App\Application\Invoice\SaveProformaSettingsHandler;
use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Recurring\IssueRecurringDocumentHandler;
use App\Application\Recurring\ListRecurringDocumentsQuery;
use App\Application\Recurring\RecurringDocumentDto;
use App\Application\Recurring\RecurringInputs;
use App\Application\Recurring\RecurringPeriodDto;
use App\Application\Recurring\RecurringScheduleHandler;
use App\Application\Recurring\SaveRecurringDocumentHandler;
use App\Application\Invoice\InvoiceInputs;
use App\Application\Invoice\InvoiceListItemDto;
use App\Application\Invoice\InvoiceTotalsDto;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\OffsetCandidateDto;
use App\Application\Invoice\OffsetCorrectionHandler;
use App\Application\Invoice\PreviewInvoiceTotalsQuery;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\UpdateInternalNoteHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Invoice\UnlockInvoiceHandler;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\RefreshInvoiceSupplierHandler;
use App\Application\Mail\DocumentDeliveryDto;
use App\Application\Mail\EmailDraftDto;
use App\Application\Mail\GetMailSettingsQuery;
use App\Application\Mail\ListDocumentDeliveriesQuery;
use App\Application\Mail\ListMailTemplatesQuery;
use App\Application\Mail\MailInputs;
use App\Application\Mail\MailSettingsDto;
use App\Application\Mail\MailTemplateDto;
use App\Application\Mail\MailTestResultDto;
use App\Application\Mail\PrepareInvoiceEmailQuery;
use App\Application\Mail\PreviewMailTemplateQuery;
use App\Application\Mail\RenderedMailDto;
use App\Application\Mail\ResetMailTemplateHandler;
use App\Application\Mail\SendInvoiceEmailHandler;
use App\Application\Mail\SendMailTemplatePreviewHandler;
use App\Application\Mail\SendTestEmailHandler;
use App\Application\Mail\UpdateMailSettingsHandler;
use App\Application\Mail\UpdateMailTemplateHandler;
use App\Application\Invoice\UpdateTagsHandler;
use App\Application\Invoice\UpdateCategoriesHandler;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\NumberSeries\NextNumberDto;
use App\Application\NumberSeries\NumberSeriesDto;
use App\Application\NumberSeries\NumberSeriesInputs;
use App\Application\NumberSeries\PreviewNextNumberQuery;
use App\Application\NumberSeries\SaveNumberSeriesHandler;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Registry\LookupBusinessRegistryQuery;
use App\Application\Registry\RegistryInputs;
use App\Application\Registry\RegistrySubjectDto;
use App\Application\Schema\S;
use App\Application\Shared\TenantContext;
use App\Application\Tax\GetLegislationParametersQuery;
use App\Application\Tax\GetTaxOverviewQuery;
use App\Application\Tax\LegislationParametersDto;
use App\Application\Tax\ListTaxYearsQuery;
use App\Application\Tax\RecalculateClosedYearHandler;
use App\Application\Tax\SaveTaxYearProfileHandler;
use App\Application\Tax\TaxInputs;
use App\Application\Tax\TaxOverviewDto;
use App\Application\Tax\TaxYearSummaryDto;
use App\Application\Registry\LookupVatPayerQuery;
use App\Application\Registry\VatSubjectDto;
use App\Application\Upload\GetUploadFormatsQuery;
use App\Application\Upload\UploadFormatsDto;
use App\Application\Vat\DeleteVatRegistrationHandler;
use App\Application\Vat\EndVatRegistrationHandler;
use App\Application\Vat\GetVatStatusQuery;
use App\Application\Vat\ListVatRatesQuery;
use App\Application\Vat\ListVatRegistrationsQuery;
use App\Application\Vat\VatRateDto;
use App\Application\Vat\SaveVatRegistrationHandler;
use App\Application\Vat\VatInputs;
use App\Application\Vat\VatRegistrationsDto;
use App\Application\Vat\VatStatusDto;
use App\Model\Shared\NotFound;


/**
 * Registr operací REST API (/api/v1) a MCP serveru (/mcp). Názvy jsou snake_case MCP toolů,
 * popisy v translátoru (lang/mcp.cs.neon). Nová funkce = nová služba + jeden záznam tady.
 */
final class ApiOperations
{
	/** @var list<Operation>|null */
	private ?array $operations = null;


	public function __construct(
		private readonly ListCompaniesQuery $listCompanies,
		private readonly CreateCompanyHandler $createCompany,
		private readonly GetCompanySettingsQuery $getSettings,
		private readonly CompanyLogoHandler $companyLogo,
		private readonly UpdateCompanySettingsHandler $updateSettings,
		private readonly ListBankAccountsQuery $listBankAccounts,
		private readonly SaveBankAccountHandler $saveBankAccount,
		private readonly ListUnitsQuery $listUnits,
		private readonly SaveUnitHandler $saveUnit,
		private readonly DeleteUnitHandler $deleteUnit,
		private readonly ListPaymentMethodsQuery $listPaymentMethods,
		private readonly SavePaymentMethodHandler $savePaymentMethod,
		private readonly ListNumberSeriesQuery $listSeries,
		private readonly SaveNumberSeriesHandler $saveSeries,
		private readonly PreviewNextNumberQuery $previewNumber,
		private readonly ListContactsQuery $listContacts,
		private readonly SaveContactHandler $saveContact,
		private readonly DeactivateContactHandler $deactivateContact,
		private readonly LookupBusinessRegistryQuery $lookupRegistry,
		private readonly ListInvoicesQuery $listInvoices,
		private readonly GetInvoiceQuery $getInvoice,
		private readonly CreateInvoiceDraftHandler $createDraft,
		private readonly UpdateInvoiceHandler $updateInvoice,
		private readonly UnlockInvoiceHandler $unlockInvoice,
		private readonly MarkInvoiceSentHandler $markSent,
		private readonly RefreshInvoiceSupplierHandler $refreshSupplier,
		private readonly SendInvoiceEmailHandler $sendEmail,
		private readonly PrepareInvoiceEmailQuery $prepareEmail,
		private readonly ListDocumentDeliveriesQuery $deliveries,
		private readonly GetMailSettingsQuery $getMailSettings,
		private readonly UpdateMailSettingsHandler $updateMailSettings,
		private readonly SendTestEmailHandler $testEmail,
		private readonly ListMailTemplatesQuery $mailTemplates,
		private readonly UpdateMailTemplateHandler $updateMailTemplate,
		private readonly ResetMailTemplateHandler $resetMailTemplate,
		private readonly PreviewMailTemplateQuery $previewMailTemplate,
		private readonly SendMailTemplatePreviewHandler $sendPreview,
		private readonly DeleteInvoiceHandler $deleteInvoice,
		private readonly IssueInvoiceHandler $issue,
		private readonly CancelInvoiceHandler $cancel,
		private readonly RecordPaymentHandler $recordPayment,
		private readonly OffsetCorrectionHandler $offsetCorrection,
		private readonly PreviewInvoiceTotalsQuery $previewTotals,
		private readonly DeletePaymentHandler $deletePayment,
		private readonly IssueInvoiceFromProformaHandler $invoiceFromProforma,
		private readonly SaveProformaSettingsHandler $proformaSettings,
		private readonly ProformaInvoiceMailService $proformaMailer,
		private readonly ListRecurringDocumentsQuery $listRecurring,
		private readonly SaveRecurringDocumentHandler $saveRecurring,
		private readonly RecurringScheduleHandler $recurringSchedule,
		private readonly IssueRecurringDocumentHandler $issueRecurring,
		private readonly UpdateInternalNoteHandler $updateNote,
		private readonly UpdateTagsHandler $updateTags,
		private readonly UpdateCategoriesHandler $updateCategories,
		private readonly GetInvoicePdfQuery $pdf,
		private readonly ListTaxYearsQuery $listTaxYears,
		private readonly GetTaxOverviewQuery $taxOverview,
		private readonly SaveTaxYearProfileHandler $saveTaxProfile,
		private readonly RecalculateClosedYearHandler $recalculateTaxYear,
		private readonly GetLegislationParametersQuery $legislation,
		private readonly ImportBankStatementHandler $importStatement,
		private readonly ListBankStatementImportsQuery $listStatements,
		private readonly ListBankTransactionsQuery $listTransactions,
		private readonly GetBankTransactionQuery $getTransaction,
		private readonly AssignBankTransactionHandler $assignTransaction,
		private readonly UnassignBankTransactionHandler $unassignTransaction,
		private readonly IgnoreBankTransactionHandler $ignoreTransaction,
		private readonly MatchBankTransactionsHandler $matchTransactions,
		private readonly ImportDocumentsHandler $importDocuments,
		private readonly ListDocumentImportsQuery $listDocumentImports,
		private readonly GetInvoiceSourceQuery $invoiceSource,
		private readonly ListCategoriesQuery $listCategories,
		private readonly SaveCategoryHandler $saveCategory,
		private readonly DeleteCategoryHandler $deleteCategory,
		private readonly SaveCategoryDefaultsHandler $saveCategoryDefaults,
		private readonly ListReceivedDocumentsQuery $listReceived,
		private readonly GetReceivedDocumentQuery $getReceived,
		private readonly SaveReceivedDocumentHandler $saveReceived,
		private readonly RecordReceivedDocumentHandler $recordReceived,
		private readonly DeleteReceivedDocumentHandler $deleteReceived,
		private readonly CancelReceivedDocumentHandler $cancelReceived,
		private readonly RecordReceivedPaymentHandler $receivedPayment,
		private readonly DocumentAttachmentsHandler $attachments,
		private readonly CreateReceivedFromTransactionHandler $receivedFromTransaction,
		private readonly SaveBankSettingsHandler $bankSettings,
		private readonly CategorizeBankTransactionHandler $categorizeTransaction,
		private readonly PaymentRulesHandler $rules,
		private readonly CashJournalQuery $journal,
		private readonly IncomeExpenseStatsQuery $stats,
		private readonly ListVatRegistrationsQuery $listVatRegistrations,
		private readonly GetVatStatusQuery $vatStatus,
		private readonly SaveVatRegistrationHandler $saveVatRegistration,
		private readonly EndVatRegistrationHandler $endVatRegistration,
		private readonly DeleteVatRegistrationHandler $deleteVatRegistration,
		private readonly LookupVatPayerQuery $lookupVatPayer,
		private readonly ListVatRatesQuery $listVatRates,
		private readonly GetUploadFormatsQuery $uploadFormats,
		private readonly \App\Application\Contact\CheckContactVatHandler $checkContactVat,
		private readonly \App\Application\Expense\CheckReceivedSupplierQuery $checkReceivedSupplier,
		private readonly \App\Application\Invoice\CreateCorrectionDraftHandler $createCorrection,
		private readonly \App\Application\Vat\GetVatSummaryQuery $vatSummary,
	) {
	}


	/** @return list<Operation> */
	public function all(): array
	{
		return $this->operations ??= $this->build();
	}


	public function byName(string $name): ?Operation
	{
		foreach ($this->all() as $operation) {
			if ($operation->name === $name) {
				return $operation;
			}
		}
		return null;
	}


	/** @throws NotFound firma neexistuje nebo nepatří účtu (navenek stejně jako cizí doklad) */
	private function companyContext(TenantContext $ctx, int $companyId): TenantContext
	{
		foreach ($this->listCompanies->handle($ctx) as $company) {
			if ($company->id === $companyId) {
				return $ctx->withCompany($companyId);
			}
		}
		throw NotFound::entity('company', $companyId);
	}


	/** @return list<Operation> */
	private function build(): array
	{
		// companyId z cesty musí patřit účtu z tokenu – druhá pojistka k ověření firmy v každé službě
		$c = fn(TenantContext $ctx, array $p): TenantContext => $this->companyContext($ctx, (int) $p['companyId']);
		$companyPath = '/companies/{companyId}';
		$inv = $companyPath . '/invoices';
		$pr = $companyPath . '/payment-requests';
		$rd = $companyPath . '/recurring-documents';
		$request = IssuedDocumentKind::PaymentRequest;
		$od = $companyPath . '/corrections';
		$correction = IssuedDocumentKind::Correction;
		$tax = $companyPath . '/tax-years';
		$tx = $companyPath . '/bank-transactions';
		$cat = $companyPath . '/categories';
		$rec = $companyPath . '/received-documents';

		return [
			// firmy účtu
			new Operation('list_companies', 'GET', '/companies', [], null,
				fn(TenantContext $ctx) => $this->listCompanies->handle($ctx), outputList: CompanySummaryDto::class, readOnly: true),
			new Operation('create_company', 'POST', '/companies', [], CompanyInputs::company(),
				fn(TenantContext $ctx, array $p, array $in) => $this->createCompany->handle($ctx, $in), output: CompanyDto::class, status: 201, mcp: false),

			// faktury
			new Operation('list_invoices', 'GET', $inv, ['companyId'], InvoiceInputs::filter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listInvoices->handle($c($ctx, $p), $in), outputList: InvoiceListItemDto::class, readOnly: true),
			new Operation('get_invoice', 'GET', $inv . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->getInvoice->handle($c($ctx, $p), (int) $p['id']), output: InvoiceDto::class, readOnly: true),
			new Operation('create_invoice_draft', 'POST', $inv, ['companyId'], InvoiceInputs::invoice(),
				fn(TenantContext $ctx, array $p, array $in) => $this->createDraft->handle($c($ctx, $p), $in), output: InvoiceDto::class, status: 201),
			new Operation('preview_invoice_totals', 'POST', $inv . '/preview', ['companyId'], InvoiceInputs::invoice(),
				fn(TenantContext $ctx, array $p, array $in) => $this->previewTotals->handle($c($ctx, $p), $in), output: InvoiceTotalsDto::class, readOnly: true),
			new Operation('update_invoice', 'PUT', $inv . '/{id}', ['companyId', 'id'], InvoiceInputs::invoice(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateInvoice->handle($c($ctx, $p), (int) $p['id'], $in), output: InvoiceDto::class),
			new Operation('delete_invoice', 'DELETE', $inv . '/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->deleteInvoice->handle($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true),
			new Operation('update_invoice_meta', 'PATCH', $inv . '/{id}', ['companyId', 'id'], S::object([
				'internalNote' => S::text()->nullable()->description('Interní poznámka (jde měnit i po vystavení)'),
				'tags' => S::listOf(S::string(50))->max(20)->description('Štítky (jdou měnit i po vystavení)'),
			]), function (TenantContext $ctx, array $p, array $in) use ($c): InvoiceDto {
				$ctx = $c($ctx, $p);
				$result = null;
				if (array_key_exists('internalNote', $in)) {
					$result = $this->updateNote->handle($ctx, (int) $p['id'], (string) ($in['internalNote'] ?? ''));
				}
				if (array_key_exists('tags', $in)) {
					$result = $this->updateTags->handle($ctx, (int) $p['id'], array_values(array_map('strval', (array) $in['tags'])));
				}
				return $result ?? $this->getInvoice->handle($ctx, (int) $p['id']);
			}, output: InvoiceDto::class),
			new Operation('update_invoice_categories', 'PUT', $inv . '/{id}/categories', ['companyId', 'id'], InvoiceInputs::categories(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateCategories->handle($c($ctx, $p), (int) $p['id'], $in), output: InvoiceDto::class),
			new Operation('issue_invoice', 'POST', $inv . '/{id}/issue', ['companyId', 'id'], S::object([
				'manualNumber' => S::string(20)->nullable()->description('Ručně zadané číslo (musí odpovídat formátu řady a být volné)'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->issue->handle($c($ctx, $p), (int) $p['id'], isset($in['manualNumber']) ? (string) $in['manualNumber'] : null),
				output: InvoiceDto::class, destructive: true, idempotencyKey: true),
			new Operation('cancel_invoice', 'POST', $inv . '/{id}/cancel', ['companyId', 'id'], S::object([
				'reason' => S::string()->required()->description('Důvod storna'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->cancel->handle($c($ctx, $p), (int) $p['id'], (string) ($in['reason'] ?? '')),
				output: InvoiceDto::class, destructive: true),
			new Operation('record_payment', 'POST', $inv . '/{id}/payments', ['companyId', 'id'], InvoiceInputs::payment(),
				fn(TenantContext $ctx, array $p, array $in) => $this->recordPayment->handle($c($ctx, $p), (int) $p['id'], $in),
				output: InvoiceDto::class, status: 201, idempotencyKey: true),
			new Operation('delete_payment', 'DELETE', $inv . '/{id}/payments/{paymentId}', ['companyId', 'id', 'paymentId'], null,
				fn(TenantContext $ctx, array $p) => $this->deletePayment->handle($c($ctx, $p), (int) $p['paymentId'], (int) $p['id']),
				output: InvoiceDto::class, destructive: true),
			new Operation('get_invoice_pdf', 'GET', $inv . '/{id}/pdf', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->pdf->handle($c($ctx, $p), (int) $p['id']), readOnly: true),
			new Operation('get_invoice_source', 'GET', $inv . '/{id}/source', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->invoiceSource->handle($c($ctx, $p), (int) $p['id']), readOnly: true),

			// výzvy k úhradě: podklad k platbě, ne účetní doklad
			new Operation('list_payment_requests', 'GET', $pr, ['companyId'], InvoiceInputs::filter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listInvoices->handle($c($ctx, $p), $in, $request), outputList: InvoiceListItemDto::class, readOnly: true),
			new Operation('get_payment_request', 'GET', $pr . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->getInvoice->handle($c($ctx, $p), (int) $p['id'], $request), output: InvoiceDto::class, readOnly: true),
			new Operation('create_payment_request', 'POST', $pr, ['companyId'], InvoiceInputs::invoice(),
				fn(TenantContext $ctx, array $p, array $in) => $this->createDraft->handle($c($ctx, $p), $in, $request), output: InvoiceDto::class, status: 201),
			new Operation('update_payment_request', 'PUT', $pr . '/{id}', ['companyId', 'id'], InvoiceInputs::invoice(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateInvoice->handle($c($ctx, $p), (int) $p['id'], $in, $request), output: InvoiceDto::class),
			new Operation('delete_payment_request', 'DELETE', $pr . '/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c, $request): null {
					$this->deleteInvoice->handle($c($ctx, $p), (int) $p['id'], $request);
					return null;
				}, status: 204, destructive: true),
			new Operation('issue_payment_request', 'POST', $pr . '/{id}/issue', ['companyId', 'id'], S::object([
				'manualNumber' => S::string(20)->nullable()->description('Ručně zadané číslo (musí odpovídat formátu řady výzev a být volné)'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->issue->handle($c($ctx, $p), (int) $p['id'], isset($in['manualNumber']) ? (string) $in['manualNumber'] : null, $request),
				output: InvoiceDto::class, destructive: true, idempotencyKey: true),
			new Operation('cancel_payment_request', 'POST', $pr . '/{id}/cancel', ['companyId', 'id'], S::object([
				'reason' => S::string()->nullable()->description('Důvod zrušení (nepovinný)'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->cancel->handle($c($ctx, $p), (int) $p['id'], (string) ($in['reason'] ?? ''), $request),
				output: InvoiceDto::class, destructive: true),
			new Operation('record_payment_request_payment', 'POST', $pr . '/{id}/payments', ['companyId', 'id'], InvoiceInputs::payment(),
				fn(TenantContext $ctx, array $p, array $in) => $this->recordPayment->handle($c($ctx, $p), (int) $p['id'], $in, $request),
				output: InvoiceDto::class, status: 201, idempotencyKey: true),
			new Operation('delete_payment_request_payment', 'DELETE', $pr . '/{id}/payments/{paymentId}', ['companyId', 'id', 'paymentId'], null,
				fn(TenantContext $ctx, array $p) => $this->deletePayment->handle($c($ctx, $p), (int) $p['paymentId'], (int) $p['id'], $request),
				output: InvoiceDto::class, destructive: true),
			new Operation('issue_invoice_from_payment_request', 'POST', $pr . '/{id}/invoice', ['companyId', 'id'], InvoiceInputs::invoiceFromProforma(),
				fn(TenantContext $ctx, array $p, array $in) => $this->invoiceFromProforma->handle($c($ctx, $p), (int) $p['id'], $in),
				output: InvoiceDto::class, status: 201, destructive: true, idempotencyKey: true),
			new Operation('update_payment_request_settings', 'PUT', $companyPath . '/payment-request-settings', ['companyId'], InvoiceInputs::proformaSettings(),
				fn(TenantContext $ctx, array $p, array $in) => $this->proformaSettings->handle($c($ctx, $p), $in), output: CompanyDto::class, mcp: false),
			new Operation('prepare_payment_request_email', 'GET', $pr . '/{id}/emails/draft', ['companyId', 'id'], MailInputs::prepare(),
				fn(TenantContext $ctx, array $p, array $in) => $this->prepareEmail->handle($c($ctx, $p), (int) $p['id'], $in, $request), output: EmailDraftDto::class, readOnly: true),
			new Operation('send_payment_request_email', 'POST', $pr . '/{id}/emails', ['companyId', 'id'], MailInputs::send(),
				fn(TenantContext $ctx, array $p, array $in) => $this->sendEmail->handle($c($ctx, $p), (int) $p['id'], $in, $request),
				output: DocumentDeliveryDto::class, status: 201, destructive: true, idempotencyKey: true),
			new Operation('list_payment_request_deliveries', 'GET', $pr . '/{id}/deliveries', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->deliveries->handle($c($ctx, $p), (int) $p['id'], kind: $request), outputList: DocumentDeliveryDto::class, readOnly: true),
			new Operation('mark_payment_request_sent', 'POST', $pr . '/{id}/mark-sent', ['companyId', 'id'], MailInputs::markSent(),
				fn(TenantContext $ctx, array $p, array $in) => $this->markSent->handle($c($ctx, $p), (int) $p['id'], $in, $request), output: InvoiceDto::class),
			new Operation('unlock_payment_request', 'POST', $pr . '/{id}/unlock', ['companyId', 'id'], MailInputs::unlock(),
				fn(TenantContext $ctx, array $p, array $in) => $this->unlockInvoice->handle($c($ctx, $p), (int) $p['id'], isset($in['reason']) ? (string) $in['reason'] : null, $request),
				output: InvoiceDto::class, destructive: true),
			new Operation('send_pending_payment_request_invoices', 'POST', $companyPath . '/payment-request-invoices/send', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => ['sent' => $this->proformaMailer->sendPending($c($ctx, $p))], destructive: true),
			new Operation('get_payment_request_pdf', 'GET', $pr . '/{id}/pdf', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->pdf->handle($c($ctx, $p), (int) $p['id'], $request), readOnly: true),

			// opravné daňové doklady k fakturám plátce
			new Operation('create_correction_document', 'POST', $inv . '/{id}/corrections', ['companyId', 'id'], InvoiceInputs::correction(),
				fn(TenantContext $ctx, array $p, array $in) => $this->createCorrection->handle($c($ctx, $p), (int) $p['id'], $in), output: InvoiceDto::class, status: 201),
			new Operation('list_correction_documents', 'GET', $od, ['companyId'], InvoiceInputs::filter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listInvoices->handle($c($ctx, $p), $in, $correction), outputList: InvoiceListItemDto::class, readOnly: true),
			new Operation('get_correction_document', 'GET', $od . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->getInvoice->handle($c($ctx, $p), (int) $p['id'], $correction), output: InvoiceDto::class, readOnly: true),
			new Operation('update_correction_document', 'PUT', $od . '/{id}', ['companyId', 'id'], InvoiceInputs::invoice(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateInvoice->handle($c($ctx, $p), (int) $p['id'], $in, $correction), output: InvoiceDto::class),
			new Operation('delete_correction_document', 'DELETE', $od . '/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c, $correction): null {
					$this->deleteInvoice->handle($c($ctx, $p), (int) $p['id'], $correction);
					return null;
				}, status: 204, destructive: true),
			new Operation('issue_correction_document', 'POST', $od . '/{id}/issue', ['companyId', 'id'], S::object([
				'manualNumber' => S::string(20)->nullable()->description('Ručně zadané číslo (formát řady OD)'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->issue->handle($c($ctx, $p), (int) $p['id'], isset($in['manualNumber']) ? (string) $in['manualNumber'] : null, $correction),
				output: InvoiceDto::class, destructive: true, idempotencyKey: true),
			new Operation('record_correction_refund', 'POST', $od . '/{id}/payments', ['companyId', 'id'], InvoiceInputs::payment(),
				fn(TenantContext $ctx, array $p, array $in) => $this->recordPayment->handle($c($ctx, $p), (int) $p['id'], $in, $correction),
				output: InvoiceDto::class, status: 201, idempotencyKey: true),
			new Operation('list_correction_offset_candidates', 'GET', $od . '/{id}/offset-candidates', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->offsetCorrection->candidates($c($ctx, $p), (int) $p['id']), outputList: OffsetCandidateDto::class, readOnly: true),
			new Operation('offset_correction_document', 'POST', $od . '/{id}/offsets', ['companyId', 'id'], InvoiceInputs::correctionOffset(),
				fn(TenantContext $ctx, array $p, array $in) => $this->offsetCorrection->handle($c($ctx, $p), (int) $p['id'], $in),
				output: InvoiceDto::class, status: 201, idempotencyKey: true),
			new Operation('mark_correction_document_sent', 'POST', $od . '/{id}/mark-sent', ['companyId', 'id'], MailInputs::markSent(),
				fn(TenantContext $ctx, array $p, array $in) => $this->markSent->handle($c($ctx, $p), (int) $p['id'], $in, $correction), output: InvoiceDto::class),
			new Operation('send_correction_document_email', 'POST', $od . '/{id}/emails', ['companyId', 'id'], MailInputs::send(),
				fn(TenantContext $ctx, array $p, array $in) => $this->sendEmail->handle($c($ctx, $p), (int) $p['id'], $in, $correction),
				output: DocumentDeliveryDto::class, status: 201, destructive: true, idempotencyKey: true),
			new Operation('get_correction_pdf', 'GET', $od . '/{id}/pdf', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->pdf->handle($c($ctx, $p), (int) $p['id'], $correction), readOnly: true),

			// pravidelné doklady (předplatné): šablona vystavuje výzvu k úhradě nebo fakturu v intervalu
			new Operation('list_recurring_documents', 'GET', $rd, ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listRecurring->handle($c($ctx, $p)), outputList: RecurringDocumentDto::class, readOnly: true),
			new Operation('get_recurring_document', 'GET', $rd . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->listRecurring->get($c($ctx, $p), (int) $p['id']), output: RecurringDocumentDto::class, readOnly: true),
			new Operation('create_recurring_document', 'POST', $rd, ['companyId'], RecurringInputs::template(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveRecurring->handle($c($ctx, $p), null, $in), output: RecurringDocumentDto::class, status: 201),
			new Operation('update_recurring_document', 'PUT', $rd . '/{id}', ['companyId', 'id'], RecurringInputs::template(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveRecurring->handle($c($ctx, $p), (int) $p['id'], $in), output: RecurringDocumentDto::class),
			new Operation('delete_recurring_document', 'DELETE', $rd . '/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->saveRecurring->delete($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true),
			new Operation('pause_recurring_document', 'POST', $rd . '/{id}/pause', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->recurringSchedule->pause($c($ctx, $p), (int) $p['id']), output: RecurringDocumentDto::class),
			new Operation('resume_recurring_document', 'POST', $rd . '/{id}/resume', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->recurringSchedule->resume($c($ctx, $p), (int) $p['id']), output: RecurringDocumentDto::class),
			new Operation('skip_recurring_period', 'POST', $rd . '/{id}/skip', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->recurringSchedule->skip($c($ctx, $p), (int) $p['id']), output: RecurringDocumentDto::class, destructive: true),
			new Operation('issue_recurring_document_now', 'POST', $rd . '/{id}/issue', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->issueRecurring->handle($c($ctx, $p), (int) $p['id']),
				output: InvoiceDto::class, status: 201, destructive: true, idempotencyKey: true),
			new Operation('preview_recurring_document', 'GET', $rd . '/{id}/preview', ['companyId', 'id'], RecurringInputs::preview(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listRecurring->preview($c($ctx, $p), (int) $p['id'], $in), outputList: RecurringPeriodDto::class, readOnly: true),
			new Operation('list_recurring_document_documents', 'GET', $rd . '/{id}/documents', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->listRecurring->documents($c($ctx, $p), (int) $p['id']), outputList: InvoiceListItemDto::class, readOnly: true),

			// odeslání e-mailem, zámek dokladu
			new Operation('prepare_invoice_email', 'GET', $inv . '/{id}/emails/draft', ['companyId', 'id'], MailInputs::prepare(),
				fn(TenantContext $ctx, array $p, array $in) => $this->prepareEmail->handle($c($ctx, $p), (int) $p['id'], $in), output: EmailDraftDto::class, readOnly: true),
			new Operation('send_invoice_email', 'POST', $inv . '/{id}/emails', ['companyId', 'id'], MailInputs::send(),
				fn(TenantContext $ctx, array $p, array $in) => $this->sendEmail->handle($c($ctx, $p), (int) $p['id'], $in),
				output: DocumentDeliveryDto::class, status: 201, destructive: true, idempotencyKey: true),
			new Operation('list_invoice_deliveries', 'GET', $inv . '/{id}/deliveries', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->deliveries->handle($c($ctx, $p), (int) $p['id']), outputList: DocumentDeliveryDto::class, readOnly: true),
			new Operation('get_invoice_delivery', 'GET', $inv . '/{id}/deliveries/{deliveryId}', ['companyId', 'id', 'deliveryId'], null,
				fn(TenantContext $ctx, array $p) => $this->deliveries->get($c($ctx, $p), (int) $p['id'], (int) $p['deliveryId']), output: DocumentDeliveryDto::class, readOnly: true),
			new Operation('mark_invoice_sent', 'POST', $inv . '/{id}/mark-sent', ['companyId', 'id'], MailInputs::markSent(),
				fn(TenantContext $ctx, array $p, array $in) => $this->markSent->handle($c($ctx, $p), (int) $p['id'], $in), output: InvoiceDto::class),
			new Operation('unlock_invoice', 'POST', $inv . '/{id}/unlock', ['companyId', 'id'], MailInputs::unlock(),
				fn(TenantContext $ctx, array $p, array $in) => $this->unlockInvoice->handle($c($ctx, $p), (int) $p['id'], isset($in['reason']) ? (string) $in['reason'] : null),
				output: InvoiceDto::class, destructive: true),
			new Operation('refresh_invoice_supplier', 'POST', $inv . '/{id}/refresh-supplier', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->refreshSupplier->handle($c($ctx, $p), (int) $p['id']), output: InvoiceDto::class),

			// nastavení odesílání a šablony e-mailů
			new Operation('get_mail_settings', 'GET', $companyPath . '/mail-settings', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->getMailSettings->handle($c($ctx, $p)), output: MailSettingsDto::class, readOnly: true),
			new Operation('update_mail_settings', 'PUT', $companyPath . '/mail-settings', ['companyId'], MailInputs::settings(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateMailSettings->handle($c($ctx, $p), $in), output: MailSettingsDto::class),
			new Operation('send_test_email', 'POST', $companyPath . '/mail-settings/test', ['companyId'], MailInputs::test(),
				fn(TenantContext $ctx, array $p, array $in) => $this->testEmail->handle($c($ctx, $p), $in), output: MailTestResultDto::class),
			new Operation('list_mail_templates', 'GET', $companyPath . '/mail-templates', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->mailTemplates->handle($c($ctx, $p)), outputList: MailTemplateDto::class, readOnly: true),
			new Operation('get_mail_template', 'GET', $companyPath . '/mail-templates/{type}', ['companyId', 'type'], null,
				fn(TenantContext $ctx, array $p) => $this->mailTemplates->get($c($ctx, $p), (string) $p['type']), output: MailTemplateDto::class, readOnly: true, enumParams: ['type' => MailInputs::templateTypes()]),
			new Operation('update_mail_template', 'PUT', $companyPath . '/mail-templates/{type}', ['companyId', 'type'], MailInputs::template(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateMailTemplate->handle($c($ctx, $p), (string) $p['type'], $in), output: MailTemplateDto::class, enumParams: ['type' => MailInputs::templateTypes()]),
			new Operation('reset_mail_template', 'POST', $companyPath . '/mail-templates/{type}/reset', ['companyId', 'type'], null,
				fn(TenantContext $ctx, array $p) => $this->resetMailTemplate->handle($c($ctx, $p), (string) $p['type']), output: MailTemplateDto::class, destructive: true, enumParams: ['type' => MailInputs::templateTypes()]),
			new Operation('preview_mail_template', 'POST', $companyPath . '/mail-templates/{type}/preview', ['companyId', 'type'], MailInputs::preview(),
				fn(TenantContext $ctx, array $p, array $in) => $this->previewMailTemplate->handle($c($ctx, $p), (string) $p['type'], $in), output: RenderedMailDto::class, readOnly: true, enumParams: ['type' => MailInputs::templateTypes()]),
			new Operation('send_mail_template_preview', 'POST', $companyPath . '/mail-templates/{type}/preview/send', ['companyId', 'type'], MailInputs::previewSend(),
				fn(TenantContext $ctx, array $p, array $in) => $this->sendPreview->handle($c($ctx, $p), (string) $p['type'], $in), output: MailTestResultDto::class, enumParams: ['type' => MailInputs::templateTypes()]),

			// migrace: import vydaných faktur z jiného systému (formáty z registru parserů, nejdřív dryRun)
			new Operation('import_documents', 'POST', $companyPath . '/document-imports', ['companyId'], ImportInputs::import($this->listDocumentImports->formats()),
				fn(TenantContext $ctx, array $p, array $in) => $this->importDocuments->handle($c($ctx, $p), $in),
				output: DocumentImportResultDto::class, status: 201, idempotencyKey: true),
			new Operation('list_document_imports', 'GET', $companyPath . '/document-imports', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listDocumentImports->handle($c($ctx, $p)), outputList: DocumentImportDto::class, readOnly: true),

			// banka: import výpisů (formáty z registru parserů) a párování plateb s fakturami
			new Operation('import_bank_statement', 'POST', $companyPath . '/bank-statements', ['companyId'], BankInputs::import($this->listStatements->formats()),
				fn(TenantContext $ctx, array $p, array $in) => $this->importStatement->handle($c($ctx, $p), $in),
				output: ImportResultDto::class, status: 201, idempotencyKey: true),
			new Operation('list_bank_statements', 'GET', $companyPath . '/bank-statements', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listStatements->handle($c($ctx, $p)), outputList: BankStatementImportDto::class, readOnly: true),
			new Operation('list_bank_transactions', 'GET', $tx, ['companyId'], BankInputs::filter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listTransactions->handle($c($ctx, $p), $in), outputList: BankTransactionDto::class, readOnly: true),
			new Operation('get_bank_transaction', 'GET', $tx . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->getTransaction->handle($c($ctx, $p), (int) $p['id']), output: BankTransactionDetailDto::class, readOnly: true),
			new Operation('update_bank_transaction', 'PATCH', $tx . '/{id}', ['companyId', 'id'], BankInputs::update(),
				fn(TenantContext $ctx, array $p, array $in) => $this->ignoreTransaction->handle($c($ctx, $p), (int) $p['id'], $in), output: BankTransactionDetailDto::class),
			new Operation('assign_bank_transaction', 'POST', $tx . '/{id}/payments', ['companyId', 'id'], BankInputs::assign(),
				fn(TenantContext $ctx, array $p, array $in) => $this->assignTransaction->handle($c($ctx, $p), (int) $p['id'], $in),
				output: BankTransactionDetailDto::class, status: 201, idempotencyKey: true),
			new Operation('unassign_bank_transaction', 'DELETE', $tx . '/{id}/payments/{paymentId}', ['companyId', 'id', 'paymentId'], null,
				fn(TenantContext $ctx, array $p) => $this->unassignTransaction->handle($c($ctx, $p), (int) $p['id'], (int) $p['paymentId']),
				output: BankTransactionDetailDto::class, destructive: true),
			new Operation('create_received_from_transaction', 'POST', $tx . '/{id}/received-document', ['companyId', 'id'], ReceivedInputs::document(),
				fn(TenantContext $ctx, array $p, array $in) => $this->receivedFromTransaction->handle($c($ctx, $p), (int) $p['id'], array_filter($in, static fn($v) => $v !== null && $v !== [])),
				output: ReceivedDocumentDto::class, status: 201, idempotencyKey: true),
			new Operation('categorize_bank_transaction', 'PUT', $tx . '/{id}/category', ['companyId', 'id'], BankInputs::categorize(),
				fn(TenantContext $ctx, array $p, array $in) => $this->categorizeTransaction->handle($c($ctx, $p), (int) $p['id'], $in), output: BankTransactionDetailDto::class),
			new Operation('list_payment_rules', 'GET', $companyPath . '/payment-rules', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->rules->list($c($ctx, $p)), outputList: PaymentRuleDto::class, readOnly: true),
			new Operation('get_payment_rule', 'GET', $companyPath . '/payment-rules/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->rules->get($c($ctx, $p), (int) $p['id']), output: PaymentRuleDto::class, readOnly: true, mcp: false),
			new Operation('create_payment_rule', 'POST', $companyPath . '/payment-rules', ['companyId'], BankInputs::rule(),
				fn(TenantContext $ctx, array $p, array $in) => $this->rules->save($c($ctx, $p), null, $in), output: PaymentRuleDto::class, status: 201),
			new Operation('update_payment_rule', 'PUT', $companyPath . '/payment-rules/{id}', ['companyId', 'id'], BankInputs::rule(),
				fn(TenantContext $ctx, array $p, array $in) => $this->rules->save($c($ctx, $p), (int) $p['id'], $in), output: PaymentRuleDto::class),
			new Operation('delete_payment_rule', 'DELETE', $companyPath . '/payment-rules/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->rules->delete($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true, mcp: false),
			new Operation('apply_payment_rules', 'POST', $companyPath . '/payment-rules/apply', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->rules->apply($c($ctx, $p)), output: PaymentRuleResultDto::class),
			new Operation('update_bank_settings', 'PUT', $companyPath . '/bank-settings', ['companyId'], BankInputs::settings(),
				fn(TenantContext $ctx, array $p, array $in) => $this->bankSettings->handle($c($ctx, $p), $in), output: CompanyDto::class, mcp: false),
			new Operation('match_bank_transactions', 'POST', $tx . '/match', ['companyId'], BankInputs::match(),
				fn(TenantContext $ctx, array $p, array $in) => $this->matchTransactions->handle($c($ctx, $p), $in), output: MatchResultDto::class),

			// přijaté doklady (faktury a účtenky od dodavatelů)
			new Operation('list_received_documents', 'GET', $rec, ['companyId'], ReceivedInputs::filter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listReceived->handle($c($ctx, $p), $in), outputList: ReceivedListItemDto::class, readOnly: true),
			new Operation('get_received_document', 'GET', $rec . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->getReceived->handle($c($ctx, $p), (int) $p['id']), output: ReceivedDocumentDto::class, readOnly: true),
			new Operation('check_received_supplier', 'GET', $rec . '/{id}/supplier-check', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->checkReceivedSupplier->handle($c($ctx, $p), (int) $p['id']), output: \App\Application\Expense\SupplierVatCheckDto::class, readOnly: true),
			new Operation('create_received_document', 'POST', $rec, ['companyId'], ReceivedInputs::create(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveReceived->handle($c($ctx, $p), null, $in), output: ReceivedDocumentDto::class, status: 201, idempotencyKey: true),
			new Operation('update_received_document', 'PUT', $rec . '/{id}', ['companyId', 'id'], ReceivedInputs::document(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveReceived->handle($c($ctx, $p), (int) $p['id'], $in), output: ReceivedDocumentDto::class),
			new Operation('record_received_document', 'POST', $rec . '/{id}/record', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->recordReceived->handle($c($ctx, $p), (int) $p['id']), output: ReceivedDocumentDto::class, idempotencyKey: true),
			new Operation('cancel_received_document', 'POST', $rec . '/{id}/cancel', ['companyId', 'id'], S::object([
				'reason' => S::string()->required()->description('Důvod storna'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->cancelReceived->handle($c($ctx, $p), (int) $p['id'], (string) ($in['reason'] ?? '')),
				output: ReceivedDocumentDto::class, destructive: true),
			new Operation('delete_received_document', 'DELETE', $rec . '/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->deleteReceived->handle($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true),
			new Operation('record_received_payment', 'POST', $rec . '/{id}/payments', ['companyId', 'id'], InvoiceInputs::payment(),
				fn(TenantContext $ctx, array $p, array $in) => $this->receivedPayment->handle($c($ctx, $p), (int) $p['id'], $in),
				output: ReceivedDocumentDto::class, status: 201, idempotencyKey: true),
			new Operation('delete_received_payment', 'DELETE', $rec . '/{id}/payments/{paymentId}', ['companyId', 'id', 'paymentId'], null,
				fn(TenantContext $ctx, array $p) => $this->receivedPayment->delete($c($ctx, $p), (int) $p['id'], (int) $p['paymentId']),
				output: ReceivedDocumentDto::class, destructive: true, mcp: false),

			new Operation('add_document_attachment', 'POST', $rec . '/{id}/attachments', ['companyId', 'id'], ReceivedInputs::attachment(),
				fn(TenantContext $ctx, array $p, array $in) => $this->attachments->add($c($ctx, $p), (int) $p['id'], $in),
				output: ReceivedDocumentDto::class, status: 201, idempotencyKey: true),
			new Operation('get_document_attachment', 'GET', $rec . '/{id}/attachments/{attachmentId}', ['companyId', 'id', 'attachmentId'], null,
				fn(TenantContext $ctx, array $p) => $this->attachments->download($c($ctx, $p), (int) $p['id'], (int) $p['attachmentId']), readOnly: true),
			new Operation('remove_document_attachment', 'DELETE', $rec . '/{id}/attachments/{attachmentId}', ['companyId', 'id', 'attachmentId'], null,
				fn(TenantContext $ctx, array $p) => $this->attachments->remove($c($ctx, $p), (int) $p['id'], (int) $p['attachmentId']),
				output: ReceivedDocumentDto::class, destructive: true, mcp: false),
			new Operation('set_primary_attachment', 'POST', $rec . '/{id}/attachments/{attachmentId}/primary', ['companyId', 'id', 'attachmentId'], null,
				fn(TenantContext $ctx, array $p) => $this->attachments->setPrimary($c($ctx, $p), (int) $p['id'], (int) $p['attachmentId']),
				output: ReceivedDocumentDto::class, mcp: false),

			// příjmy a výdaje: statistika a peněžní deník (daňová evidence)
			new Operation('get_income_expense_stats', 'GET', $companyPath . '/finance/stats', ['companyId'], FinanceInputs::stats(),
				fn(TenantContext $ctx, array $p, array $in) => $this->stats->handle($c($ctx, $p), $in), output: IncomeExpenseStatsDto::class, readOnly: true),
			new Operation('list_cash_journal', 'GET', $companyPath . '/finance/journal', ['companyId'], FinanceInputs::journal(),
				fn(TenantContext $ctx, array $p, array $in) => $this->journal->handle($c($ctx, $p), $in), output: CashJournalDto::class, readOnly: true),
			new Operation('export_cash_journal', 'GET', $companyPath . '/finance/journal.csv', ['companyId'], FinanceInputs::journal(),
				fn(TenantContext $ctx, array $p, array $in) => $this->journal->csv($c($ctx, $p), $in), readOnly: true),

			// kategorie příjmů a výdajů (skupina → kategorie, daňový režim)
			new Operation('list_categories', 'GET', $cat, ['companyId'], FinanceInputs::categoryFilter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listCategories->handle($c($ctx, $p), $in), outputList: CategoryDto::class, readOnly: true),
			new Operation('set_default_categories', 'PUT', $cat . '/defaults', ['companyId'], FinanceInputs::categoryDefaults(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveCategoryDefaults->handle($c($ctx, $p), $in), output: CompanyDto::class, mcp: false),
			new Operation('get_category', 'GET', $cat . '/{id}', ['companyId', 'id'], null,
				fn(TenantContext $ctx, array $p) => $this->listCategories->get($c($ctx, $p), (int) $p['id']), output: CategoryDto::class, readOnly: true, mcp: false),
			new Operation('create_category', 'POST', $cat, ['companyId'], FinanceInputs::category(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveCategory->handle($c($ctx, $p), null, $in), output: CategoryDto::class, status: 201),
			new Operation('update_category', 'PUT', $cat . '/{id}', ['companyId', 'id'], FinanceInputs::category(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveCategory->handle($c($ctx, $p), (int) $p['id'], $in), output: CategoryDto::class),
			new Operation('delete_category', 'DELETE', $cat . '/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->deleteCategory->handle($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true, mcp: false),

			// daňový přehled (orientační výpočet daně a odvodů OSVČ; u právnické osoby výnosy a limity)
			new Operation('list_tax_years', 'GET', $tax, ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listTaxYears->handle($c($ctx, $p)), outputList: TaxYearSummaryDto::class, readOnly: true),
			new Operation('get_tax_overview', 'GET', $tax . '/{year}', ['companyId', 'year'], TaxInputs::overview(),
				fn(TenantContext $ctx, array $p, array $in) => $this->taxOverview->handle($c($ctx, $p), (int) $p['year'], $in), output: TaxOverviewDto::class, readOnly: true),
			new Operation('save_tax_profile', 'PUT', $tax . '/{year}/profile', ['companyId', 'year'], TaxInputs::profile(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveTaxProfile->handle($c($ctx, $p), (int) $p['year'], $in), output: TaxOverviewDto::class),
			new Operation('recalculate_tax_year', 'POST', $tax . '/{year}/recalculate', ['companyId', 'year'], null,
				fn(TenantContext $ctx, array $p) => $this->recalculateTaxYear->handle($c($ctx, $p), (int) $p['year']), output: TaxOverviewDto::class),
			new Operation('get_legislation_parameters', 'GET', '/legislation/{year}', ['year'], TaxInputs::legislation(),
				fn(TenantContext $ctx, array $p, array $in) => $this->legislation->handle($ctx, (int) $p['year'], $in), output: LegislationParametersDto::class, readOnly: true),

			// číselné řady
			new Operation('list_number_series', 'GET', $companyPath . '/number-series', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listSeries->handle($c($ctx, $p)), outputList: NumberSeriesDto::class, readOnly: true),
			new Operation('create_number_series', 'POST', $companyPath . '/number-series', ['companyId'], NumberSeriesInputs::series(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveSeries->handle($c($ctx, $p), null, $in), output: NumberSeriesDto::class, status: 201, mcp: false),
			new Operation('update_number_series', 'PUT', $companyPath . '/number-series/{id}', ['companyId', 'id'], NumberSeriesInputs::series(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveSeries->handle($c($ctx, $p), (int) $p['id'], $in), output: NumberSeriesDto::class, mcp: false),
			new Operation('preview_next_number', 'GET', $companyPath . '/number-series/{id}/next-number', ['companyId', 'id'], S::object([
				'issueDate' => S::date()->required()->description('Datum vystavení YYYY-MM-DD'),
			]), fn(TenantContext $ctx, array $p, array $in) => $this->previewNumber->handle($c($ctx, $p), (int) $p['id'], (string) $in['issueDate']),
				output: NextNumberDto::class, readOnly: true),

			// kontakty (patří účtu)
			new Operation('list_contacts', 'GET', '/contacts', [], ContactInputs::filter(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listContacts->handle($ctx, $in), outputList: ContactDto::class, readOnly: true),
			new Operation('get_contact', 'GET', '/contacts/{id}', ['id'], null,
				fn(TenantContext $ctx, array $p) => $this->listContacts->get($ctx, (int) $p['id']), output: ContactDto::class, readOnly: true),
			new Operation('create_contact', 'POST', '/contacts', [], ContactInputs::contact(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveContact->handle($ctx, null, $in), output: ContactDto::class, status: 201),
			new Operation('update_contact', 'PUT', '/contacts/{id}', ['id'], ContactInputs::contact(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveContact->handle($ctx, (int) $p['id'], $in), output: ContactDto::class),
			new Operation('check_contact_vat', 'POST', '/contacts/{id}/vat-check', ['id'], null,
				fn(TenantContext $ctx, array $p) => $this->checkContactVat->handle($ctx, (int) $p['id']), output: ContactDto::class),
			new Operation('deactivate_contact', 'POST', '/contacts/{id}/deactivate', ['id'], null,
				fn(TenantContext $ctx, array $p) => $this->deactivateContact->handle($ctx, (int) $p['id']), output: ContactDto::class, mcp: false),
			// ARES: údaje subjektu podle IČO (předvyplnění kontaktu nebo firmy)
			new Operation('lookup_business_registry', 'GET', '/registry/subjects', [], RegistryInputs::lookup(),
				fn(TenantContext $ctx, array $p, array $in) => $this->lookupRegistry->handle($ctx, $in), output: RegistrySubjectDto::class, readOnly: true),

			new Operation('lookup_vat_payer', 'GET', '/registry/vat-payers', [], VatInputs::lookup(),
				fn(TenantContext $ctx, array $p, array $in) => $this->lookupVatPayer->handle($ctx, $in), output: VatSubjectDto::class, readOnly: true),

			new Operation('list_vat_rates', 'GET', '/legislation/vat-rates', [], VatInputs::rates(),
				fn(TenantContext $ctx, array $p, array $in) => $this->listVatRates->handle($ctx, $in), outputList: VatRateDto::class, readOnly: true),
			// formáty nahrávaných souborů podle knihoven serveru (převod HEIC/AVIF/WebP)
			new Operation('get_upload_formats', 'GET', '/upload-formats', [], null,
				fn(TenantContext $ctx) => $this->uploadFormats->handle($ctx), output: UploadFormatsDto::class, readOnly: true),

			new Operation('get_vat_summary', 'GET', $companyPath . '/vat-summary', ['companyId'], VatInputs::summary(),
				fn(TenantContext $ctx, array $p, array $in) => $this->vatSummary->handle($c($ctx, $p), $in), output: \App\Application\Vat\VatSummaryReportDto::class, readOnly: true),

			// registrace k DPH (intervaly plátce / identifikované osoby)
			new Operation('list_vat_registrations', 'GET', $companyPath . '/vat-registrations', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listVatRegistrations->handle($c($ctx, $p)), output: VatRegistrationsDto::class, readOnly: true),
			new Operation('get_vat_status', 'GET', $companyPath . '/vat-status', ['companyId'], VatInputs::status(),
				fn(TenantContext $ctx, array $p, array $in) => $this->vatStatus->handle($c($ctx, $p), $in), output: VatStatusDto::class, readOnly: true),
			new Operation('create_vat_registration', 'POST', $companyPath . '/vat-registrations', ['companyId'], VatInputs::registration(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveVatRegistration->handle($c($ctx, $p), null, $in), output: VatRegistrationsDto::class, status: 201),
			new Operation('update_vat_registration', 'PUT', $companyPath . '/vat-registrations/{id}', ['companyId', 'id'], VatInputs::registration(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveVatRegistration->handle($c($ctx, $p), (int) $p['id'], $in), output: VatRegistrationsDto::class),
			new Operation('end_vat_registration', 'POST', $companyPath . '/vat-registrations/{id}/end', ['companyId', 'id'], VatInputs::end(),
				fn(TenantContext $ctx, array $p, array $in) => $this->endVatRegistration->handle($c($ctx, $p), (int) $p['id'], $in), output: VatRegistrationsDto::class),
			new Operation('delete_vat_registration', 'DELETE', $companyPath . '/vat-registrations/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->deleteVatRegistration->handle($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true),

			// nastavení firmy
			new Operation('get_company_settings', 'GET', $companyPath . '/settings', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->getSettings->handle($c($ctx, $p)), output: CompanyDto::class, readOnly: true),
			new Operation('update_company_settings', 'PUT', $companyPath . '/settings', ['companyId'], CompanyInputs::company(),
				fn(TenantContext $ctx, array $p, array $in) => $this->updateSettings->handle($c($ctx, $p), $in), output: CompanyDto::class),
			new Operation('upload_company_logo', 'PUT', $companyPath . '/settings/logo', ['companyId'], CompanyInputs::logo(),
				fn(TenantContext $ctx, array $p, array $in) => $this->companyLogo->upload($c($ctx, $p), $in), output: CompanyDto::class),
			new Operation('set_company_logo_size', 'PUT', $companyPath . '/settings/logo-size', ['companyId'], CompanyInputs::logoSize(),
				fn(TenantContext $ctx, array $p, array $in) => $this->companyLogo->resize($c($ctx, $p), $in), output: CompanyDto::class),
			new Operation('get_company_logo', 'GET', $companyPath . '/settings/logo', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->companyLogo->download($c($ctx, $p)), readOnly: true),
			new Operation('delete_company_logo', 'DELETE', $companyPath . '/settings/logo', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->companyLogo->remove($c($ctx, $p)), output: CompanyDto::class, destructive: true),
			new Operation('list_bank_accounts', 'GET', $companyPath . '/bank-accounts', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listBankAccounts->handle($c($ctx, $p)), outputList: BankAccountDto::class, readOnly: true),
			new Operation('create_bank_account', 'POST', $companyPath . '/bank-accounts', ['companyId'], CompanyInputs::bankAccount(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveBankAccount->handle($c($ctx, $p), null, $in), output: BankAccountDto::class, status: 201, mcp: false),
			new Operation('update_bank_account', 'PUT', $companyPath . '/bank-accounts/{id}', ['companyId', 'id'], CompanyInputs::bankAccount(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveBankAccount->handle($c($ctx, $p), (int) $p['id'], $in), output: BankAccountDto::class, mcp: false),
			new Operation('list_units', 'GET', $companyPath . '/units', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listUnits->handle($c($ctx, $p)), outputList: UnitDto::class, readOnly: true),
			new Operation('create_unit', 'POST', $companyPath . '/units', ['companyId'], CompanyInputs::unit(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveUnit->handle($c($ctx, $p), null, $in), output: UnitDto::class, status: 201, mcp: false),
			new Operation('update_unit', 'PUT', $companyPath . '/units/{id}', ['companyId', 'id'], CompanyInputs::unit(),
				fn(TenantContext $ctx, array $p, array $in) => $this->saveUnit->handle($c($ctx, $p), (int) $p['id'], $in), output: UnitDto::class, mcp: false),
			new Operation('delete_unit', 'DELETE', $companyPath . '/units/{id}', ['companyId', 'id'], null,
				function (TenantContext $ctx, array $p) use ($c): null {
					$this->deleteUnit->handle($c($ctx, $p), (int) $p['id']);
					return null;
				}, status: 204, destructive: true, mcp: false),
			new Operation('list_payment_methods', 'GET', $companyPath . '/payment-methods', ['companyId'], null,
				fn(TenantContext $ctx, array $p) => $this->listPaymentMethods->handle($c($ctx, $p)), outputList: PaymentMethodDto::class, readOnly: true),
			new Operation('create_payment_method', 'POST', $companyPath . '/payment-methods', ['companyId'], CompanyInputs::paymentMethod(),
				fn(TenantContext $ctx, array $p, array $in) => $this->savePaymentMethod->handle($c($ctx, $p), null, $in), output: PaymentMethodDto::class, status: 201, mcp: false),
			new Operation('update_payment_method', 'PUT', $companyPath . '/payment-methods/{id}', ['companyId', 'id'], CompanyInputs::paymentMethod(),
				fn(TenantContext $ctx, array $p, array $in) => $this->savePaymentMethod->handle($c($ctx, $p), (int) $p['id'], $in), output: PaymentMethodDto::class, mcp: false),
		];
	}
}
