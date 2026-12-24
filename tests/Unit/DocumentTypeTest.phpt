<?php

/**
 * Účetní typy dokladů (ADR 0008): výzva k úhradě, nabídka a objednávka nejsou účetní doklady a nevstupují do
 * reportů; SQL podmínka reportů se skládá jen z účetních typů.
 */

declare(strict_types=1);

use App\Infrastructure\Persistence\AccountingDocuments;
use App\Model\Document\DocumentType;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

Assert::same(['invoice', 'tax_document', 'correction', 'receipt'], DocumentType::accountingValues());
Assert::false(DocumentType::Proforma->isAccounting());
Assert::false(DocumentType::Quote->isAccounting());
Assert::false(DocumentType::Order->isAccounting());
Assert::same(
	"d.type IN ('invoice', 'tax_document', 'correction', 'receipt') AND d.status <> 'draft' AND d.deleted_at IS NULL",
	AccountingDocuments::condition('d'),
);
