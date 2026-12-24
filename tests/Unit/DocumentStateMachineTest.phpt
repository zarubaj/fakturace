<?php

/** Stavový automat dokladu bez DB: draft → issued → cancelled, platby a stav úhrady, neměnnost. */

declare(strict_types=1);

use App\Model\Company\PaymentMethod;
use App\Model\Company\PaymentMethodCode;
use App\Model\Company\PaymentMethodData;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentNotEditable;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;
use App\Model\Document\DraftData;
use App\Model\Document\ItemData;
use App\Model\Document\PaymentStatus;
use App\Model\NumberSeries\DocumentNumber;
use App\Model\Shared\DomainError;
use App\Model\Shared\PartySnapshot;
use App\Model\Shared\Rounding;
use App\Tests\Unit\Helpers;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/Helpers.php';

$company = Helpers::company();
$series = Helpers::series($company);
$cash = new PaymentMethod($company, new PaymentMethodData(PaymentMethodCode::Cash, 'Hotově', Rounding::WholeCurrency, false, false));
$calc = new DocumentCalculator;
$data = static fn(array $items, ?PaymentMethod $method = null) => new DraftData(
	null, new PartySnapshot('Odběratel'), new DateTimeImmutable('2026-03-01'), new DateTimeImmutable('2026-03-15'),
	$method, null, $series, null, null, null, '', '', $items,
);
$item = new ItemData('Služba', BigDecimal::of('1'), 'ks', Money::of('999.60', 'CZK'));

$doc = new Document($company, DocumentType::Invoice, null, $data([$item], $cash), $calc);
Assert::same(DocumentStatus::Draft, $doc->getStatus());
Assert::same('1000.00', (string) $doc->getTotal()->getAmount()); // hotovost → celé Kč
Assert::same('0.40', (string) $doc->getRoundingAdjustment()->getAmount());
Assert::null($doc->getNumber());

// koncept bez položek nejde vystavit
$empty = new Document($company, DocumentType::Invoice, null, $data([], $cash), $calc);
Assert::exception(fn() => $empty->assertIssuable(), DomainError::class, 'invoice.issue.no_items');
// bez způsobu úhrady
$noMethod = new Document($company, DocumentType::Invoice, null, $data([$item]), $calc);
Assert::exception(fn() => $noMethod->assertIssuable(), DomainError::class, 'invoice.issue.no_payment_method');

// platba konceptu nejde
Assert::exception(fn() => $doc->recordPayment(new DateTimeImmutable, Money::of('1', 'CZK'), null, null, '', null), DomainError::class, 'payment.document_not_issued');

$doc->issue(new DocumentNumber('2611000001', '2611000001', 1, '2026', 1), null, new DateTimeImmutable('2026-03-01 10:00'), 'v1', $calc);
Assert::same(DocumentStatus::Issued, $doc->getStatus());
Assert::same('2611000001', $doc->getVariableSymbol());
Assert::same('Jan Test', $doc->getSupplier()->name);
Assert::same(Rounding::WholeCurrency, $doc->getRounding());
Assert::true($doc->verifyIntegrity());
Assert::same(64, strlen((string) $doc->getContentHash()));

// po vystavení jsou změny obsahu zakázané, poznámka a štítky jdou
Assert::exception(fn() => $doc->updateDraft($data([$item], $cash), $calc), DocumentNotEditable::class);
$doc->updateInternalNote('interní');
$doc->updateTags(['a', ' b ', 'a', '']);
Assert::same(['a', 'b'], $doc->getTags());
Assert::true($doc->verifyIntegrity()); // hash nezahrnuje interní údaje

// platby a stav úhrady (40 % → částečně, doplatek → zaplaceno, přeplatek)
$p1 = $doc->recordPayment(new DateTimeImmutable('2026-03-02'), Money::of('400', 'CZK'), null, null, '', null);
Assert::same(PaymentStatus::PartiallyPaid, $doc->getPaymentStatus());
$doc->recordPayment(new DateTimeImmutable('2026-03-03'), Money::of('600', 'CZK'), null, null, '', null);
Assert::same(PaymentStatus::Paid, $doc->getPaymentStatus());
Assert::true($doc->remainingAmount()->isZero());
$p3 = $doc->recordPayment(new DateTimeImmutable('2026-03-04'), Money::of('1', 'CZK'), null, null, '', null);
Assert::same(PaymentStatus::Overpaid, $doc->getPaymentStatus());
Assert::exception(fn() => $doc->recordPayment(new DateTimeImmutable, Money::of('-1', 'CZK'), null, null, '', null), DomainError::class, 'payment.amount_positive');

// po splatnosti: jen nezaplacené vystavené
Assert::false($doc->isOverdue(new DateTimeImmutable('2026-04-01')));

// storno s platbami nejde; po smazání plateb ano
Assert::exception(fn() => $doc->cancel('omyl', new DateTimeImmutable), DomainError::class, 'invoice.cancel.has_payments');
$doc->removePayment($p3);
$doc->removePayment($p1);
Assert::same(PaymentStatus::PartiallyPaid, $doc->getPaymentStatus());
Assert::true($doc->isOverdue(new DateTimeImmutable('2026-04-01')));
foreach ($doc->getPayments() as $payment) {
	$doc->removePayment($payment);
}
Assert::same(PaymentStatus::Unpaid, $doc->getPaymentStatus());
Assert::exception(fn() => $doc->cancel('  ', new DateTimeImmutable), DomainError::class, 'invoice.cancel.reason_required');
$doc->cancel('omyl', new DateTimeImmutable('2026-03-05'));
Assert::same(DocumentStatus::Cancelled, $doc->getStatus());
Assert::same('2611000001', $doc->getNumber());
// stornovaný doklad nelze zaplatit
Assert::exception(fn() => $doc->recordPayment(new DateTimeImmutable, Money::of('1', 'CZK'), null, null, '', null), DomainError::class, 'payment.document_not_issued');
Assert::exception(fn() => $doc->cancel('znovu', new DateTimeImmutable), DomainError::class, 'invoice.cancel.not_issued');
