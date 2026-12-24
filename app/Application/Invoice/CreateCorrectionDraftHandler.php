<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Company\CompanyMapper;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Document\DraftData;
use App\Model\Document\ItemData;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Koncept opravného daňového dokladu k vystavené faktuře plátce: předvyplní celou
 * fakturu se zápornými cenami (plný dobropis), uživatel může položky upravit (jen snížení), DUZP = den opravy.
 * Měna, kurz, režim a sazby z původní faktury; řada OD.
 */
final class CreateCorrectionDraftHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly NumberSeriesRepository $series,
		private readonly DocumentCalculator $calculator,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param array<mixed> $input reason, issueDate
	 * @throws DomainError correction.original_invalid | correction.no_series
	 */
	public function handle(TenantContext $ctx, int $invoiceId, array $input): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		$v = InputValidator::validate(InvoiceInputs::correction(), $input);
		$issueDate = isset($v['issueDate']) ? Formats::parseDate(CompanyMapper::str($v['issueDate']), 'issueDate') : $this->clock->today();
		return $this->transaction->run(function () use ($ctx, $invoiceId, $v, $issueDate): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$original = $this->documents->get($company->getId(), $invoiceId, type: DocumentType::Invoice);
			$series = $this->series->findDefault($company->getId(), DocumentType::Correction)
				?? throw new DomainError('correction.no_series');
			$items = [];
			foreach ($original->getItems() as $item) {
				$items[] = new ItemData($item->getName(), $item->getQuantity(), $item->getUnitCode(), $item->getUnitPrice()->negated(), $item->getCategory(), $item->getVatRate());
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$data = new DraftData(
				contact: $original->getContact(),
				customer: $original->getCustomer(),
				issueDate: $issueDate,
				dueDate: $issueDate->modify('+' . $company->getDefaultDueDays() . ' days'),
				paymentMethod: $original->getPaymentMethod(),
				bankAccount: $original->getBankAccount(),
				numberSeries: $series,
				variableSymbol: null,
				constantSymbol: $original->getConstantSymbol(),
				specificSymbol: $original->getSpecificSymbol(),
				noteBefore: '',
				noteFooter: '',
				items: $items,
				category: $original->getCategory(),
				currency: $original->getCurrency(),
				exchangeRate: $original->isForeignCurrency() ? $original->getExchangeRate() : null,
				taxableSupplyDate: $issueDate,
				vatMode: $original->getVatMode(),
				exemptionReason: $original->getExemptionReason(),
				correctionReason: CompanyMapper::str($v['reason']),
			);
			$correction = new Document($company, DocumentType::Correction, $user, $data, $this->calculator);
			$correction->linkCorrection($original, CompanyMapper::str($v['reason']));
			$this->documents->add($correction);
			$this->transaction->flush();
			$this->audit->record($ctx, 'document.draft_created', 'document', $correction->getId(), [
				'total' => (string) $correction->getTotal()->getAmount(),
				'correctionOf' => $original->getNumber(),
			]);
			return InvoiceDto::from($correction, $this->clock->today());
		});
	}
}
