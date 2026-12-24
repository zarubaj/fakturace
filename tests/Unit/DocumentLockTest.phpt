<?php

/** Zámek dokladu bez DB: úprava vystaveného neodeslaného dokladu, odeslání zamkne, odemknutí, neměnná pole. */

declare(strict_types=1);

use App\Model\Company\PaymentMethod;
use App\Model\Company\PaymentMethodCode;
use App\Model\Company\PaymentMethodData;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentNotEditable;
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
$otherSeries = Helpers::series($company, 2);
$transfer = new PaymentMethod($company, new PaymentMethodData(PaymentMethodCode::Cash, 'Hotově', Rounding::None, false, false)); // bez nutnosti účtu
$calc = new DocumentCalculator;
$data = static fn(array $items, string $issue = '2026-03-01', string $due = '2026-03-15', $s = null, ?string $vs = null) => new DraftData(
	null, new PartySnapshot('Odběratel'), new DateTimeImmutable($issue), new DateTimeImmutable($due),
	$transfer, null, $s ?? $series, $vs, null, null, '', '', $items,
);
$item = static fn(string $price) => new ItemData('Služba', BigDecimal::of('1'), 'ks', Money::of($price, 'CZK'));
$now = new DateTimeImmutable('2026-03-01 10:00');

$doc = new Document($company, DocumentType::Invoice, null, $data([$item('1000.00')]), $calc);
$doc->issue(new DocumentNumber('2611000001', '2611000001', 1, '2026', 1), null, $now, 'v1', $calc);
Assert::false($doc->isLocked());
Assert::true($doc->isEditable());
Assert::null($doc->getSentAt());
$hash = $doc->getContentHash();

// vystavený neodeslaný: obsah jde změnit, číslo a VS zůstávají, hash se mění
$doc->updateIssued($data([$item('2000.00'), $item('500.00')], '2026-03-02', '2026-03-20'), $calc);
Assert::same('2500.00', (string) $doc->getTotal()->getAmount());
Assert::same('2611000001', $doc->getNumber());
Assert::same('2611000001', $doc->getVariableSymbol());
Assert::same('2026-03-02', $doc->getIssueDate()->format('Y-m-d'));
Assert::notSame($hash, $doc->getContentHash());
Assert::true($doc->verifyIntegrity());
Assert::same(PaymentStatus::Unpaid, $doc->getPaymentStatus());

// neměnná pole a období řady
Assert::exception(fn() => $doc->updateIssued($data([$item('1')], s: $otherSeries), $calc), DomainError::class, 'invoice.edit.immutable_field');
Assert::exception(fn() => $doc->updateIssued($data([$item('1')], vs: '999'), $calc), DomainError::class, 'invoice.edit.immutable_field');
Assert::exception(fn() => $doc->updateIssued($data([$item('1')], '2025-12-31', '2026-01-10'), $calc), DomainError::class, 'invoice.edit.issue_date_period');
Assert::exception(fn() => $doc->updateIssued($data([]), $calc), DomainError::class, 'invoice.issue.no_items');
// updateDraft na vystaveném nejde (jen koncept)
Assert::exception(fn() => $doc->updateDraft($data([$item('1')]), $calc), DocumentNotEditable::class);

// platby zůstávají, změna součtu přepočte stav úhrady
$doc->recordPayment(new DateTimeImmutable('2026-03-03'), Money::of('2500', 'CZK'), null, null, '', null);
Assert::same(PaymentStatus::Paid, $doc->getPaymentStatus());
$doc->updateIssued($data([$item('3000.00')], '2026-03-02', '2026-03-20'), $calc);
Assert::same(PaymentStatus::PartiallyPaid, $doc->getPaymentStatus());

// odeslání zamkne; sent_at jen první
Assert::exception(fn() => $doc->markSent(new DateTimeImmutable('2026-02-01'), $now), DomainError::class, 'invoice.send.before_issue');
Assert::exception(fn() => $doc->markSent(new DateTimeImmutable('2026-04-01'), $now), DomainError::class, 'invoice.send.in_future');
$later = new DateTimeImmutable('2026-03-03 10:00');
$doc->markSent(new DateTimeImmutable('2026-03-02 12:00'), $later);
Assert::true($doc->isLocked());
Assert::same('2026-03-02 12:00', $doc->getSentAt()?->format('Y-m-d H:i'));
Assert::exception(fn() => $doc->updateIssued($data([$item('1')], '2026-03-02'), $calc), DocumentNotEditable::class, 'invoice.edit.locked');
Assert::exception(fn() => $doc->refreshSupplier(), DocumentNotEditable::class);
$doc->updateInternalNote('jde i zamčený');

// odemknutí a znovu zamknutí (sent_at zůstává první)
$doc->unlock();
Assert::false($doc->isLocked());
$doc->refreshSupplier();
$doc->markSent($later->modify('+1 day'), $later->modify('+1 day'));
Assert::same('2026-03-02 12:00', $doc->getSentAt()?->format('Y-m-d H:i'));
$doc->unlock();
Assert::exception(fn() => $doc->unlock(), DomainError::class, 'invoice.unlock.not_locked');

// soft delete: jen nezamčený vystavený bez plateb; číslo se uvolní, původní zůstává
$toDelete = new Document($company, DocumentType::Invoice, null, $data([$item('10')]), $calc);
$toDelete->issue(new DocumentNumber('2611000002', '2611000002', 1, '2026', 2), null, $now, 'v1', $calc);
$toDelete->recordPayment(new DateTimeImmutable('2026-03-02'), Money::of('10', 'CZK'), null, null, '', null);
Assert::exception(fn() => $toDelete->softDelete($later), DomainError::class, 'invoice.delete.has_payments');
foreach ($toDelete->getPayments() as $payment) {
	$toDelete->removePayment($payment);
}
$toDelete->markSent($later, $later);
Assert::exception(fn() => $toDelete->softDelete($later), DocumentNotEditable::class);
$toDelete->unlock();
Assert::same('2611000002', $toDelete->softDelete($later));
Assert::true($toDelete->isDeleted());
Assert::null($toDelete->getNumber());
Assert::same('2611000002', $toDelete->getDeletedNumber());
Assert::null($toDelete->verifyIntegrity());
Assert::exception(fn() => new Document($company, DocumentType::Invoice, null, $data([$item('1')]), $calc)->softDelete($later), DomainError::class, 'invoice.delete.not_issued');

// koncept nejde označit; stornovaný je zamčený a nejde odemknout
$draft = new Document($company, DocumentType::Invoice, null, $data([$item('1')]), $calc);
Assert::exception(fn() => $draft->markSent($now, $now), DomainError::class, 'invoice.send.not_issued');
foreach ($doc->getPayments() as $payment) {
	$doc->removePayment($payment);
}
$doc->cancel('omyl', $now);
Assert::true($doc->isLocked());
Assert::exception(fn() => $doc->unlock(), DomainError::class, 'invoice.unlock.not_issued');
$doc->markSent($later, $later); // storno lze poslat (šablona storna)
