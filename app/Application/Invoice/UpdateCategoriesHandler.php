<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\FieldError;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\NotFound;


/** Kategorie hlavičky a položek – interní členění, jde měnit i na zamčené a stornované faktuře. */
final class UpdateCategoriesHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly FinanceCategoryRepository $categories,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::categories() */
	public function handle(TenantContext $ctx, int $id, array $input, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		$v = InputValidator::validate(InvoiceInputs::categories(), $input);
		return $this->transaction->run(function () use ($ctx, $kind, $id, $v): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$errors = [];
			$find = function (mixed $categoryId, string $field) use ($company, &$errors) {
				if ($categoryId === null) {
					return null;
				}
				try {
					return $this->categories->get($company->getId(), (int) (is_scalar($categoryId) ? $categoryId : 0));
				} catch (NotFound) {
					$errors[] = new FieldError($field, 'not_found');
					return null;
				}
			};
			$header = $find($v['categoryId'] ?? null, 'categoryId');
			$items = [];
			$positions = array_map(static fn($item) => $item->getPosition(), $document->getItems());
			foreach (is_array($v['items'] ?? null) ? array_values($v['items']) : [] as $i => $item) {
				/** @var array<string, mixed> $item */
				$position = (int) (is_scalar($item['position'] ?? null) ? $item['position'] : 0);
				if (!in_array($position, $positions, true)) {
					$errors[] = new FieldError("items.$i.position", 'not_found');
					continue;
				}
				$items[$position] = $find($item['categoryId'] ?? null, "items.$i.categoryId");
			}
			if ($errors !== []) {
				throw new ValidationFailed($errors);
			}
			$document->changeCategories($header, $items);
			$this->transaction->flush();
			$this->audit->record($ctx, 'document.categories_updated', 'document', $id, [
				'category' => $document->getCategory()?->getPath(),
				'items' => array_map(static fn($c) => $c?->getPath(), $items),
			]);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
