<?php

/** Neměnnost zamčeného (odeslaného) dokladu nezávisle na službách: Doctrine listener a MySQL triggery na document_item. */

declare(strict_types=1);

use App\Model\Document\Document;
use App\Model\Document\DocumentItem;
use App\Model\Document\DocumentNotEditable;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant();
$invoice = $s->issued($ctx);
$s->get(App\Application\Invoice\MarkInvoiceSentHandler::class)->handle($ctx, $invoice->id); // zámek
// flush s výjimkou EntityManager zavře – každý pokus s čerstvým kontejnerem
$freshEm = static fn(): EntityManagerInterface => App\Tests\Toolkit\TestContainer::create()->getByType(EntityManagerInterface::class);
$em = $freshEm();
$conn = $s->get(EntityManagerInterface::class)->getConnection();

// listener: změna sloupce mimo whitelist (reflexí, mimo doménové metody) → výjimka
$doc = $em->find(Document::class, $invoice->id);
\assert($doc instanceof Document);
(new ReflectionProperty(Document::class, 'noteFooter'))->setValue($doc, 'podvrh');
Assert::exception(fn() => $em->flush(), DocumentNotEditable::class);
$em = $freshEm();

$item = $em->getRepository(DocumentItem::class)->findOneBy(['document' => $invoice->id]);
\assert($item instanceof DocumentItem);
(new ReflectionProperty(DocumentItem::class, 'name'))->setValue($item, 'podvrh');
Assert::exception(fn() => $em->flush(), DocumentNotEditable::class);
$em = $freshEm();

$doc = $em->find(Document::class, $invoice->id);
Assert::exception(function () use ($em, $doc): void {
	$em->remove($doc);
	$em->flush();
}, DocumentNotEditable::class);

// triggery v DB: update, delete i insert položky vystaveného dokladu
Assert::exception(fn() => $conn->executeStatement('UPDATE document_item SET name = ? WHERE document_id = ?', ['x', $invoice->id]), DbalException::class, '~neměnné~');
Assert::exception(fn() => $conn->executeStatement('DELETE FROM document_item WHERE document_id = ?', [$invoice->id]), DbalException::class, '~neměnné~');
Assert::exception(fn() => $conn->executeStatement(
	"INSERT INTO document_item (document_id, position, name, quantity, unit_code, unit_price_amount, unit_price_currency, line_total_amount, line_total_currency, line_total_with_vat_amount, line_total_with_vat_currency, created_at, updated_at)
	VALUES (?, 9, 'x', 1, 'ks', 1, 'CZK', 1, 'CZK', 1, 'CZK', NOW(), NOW())", [$invoice->id]), DbalException::class, '~nejde přidat~');

// u konceptu a vystaveného nezamčeného dokladu triggery nebrání
$draft = $s->draft($ctx);
Assert::same(1, $conn->executeStatement('UPDATE document_item SET name = ? WHERE document_id = ?', ['ok', $draft->id]));
$unlocked = $s->issued($ctx);
Assert::same(1, $conn->executeStatement('UPDATE document_item SET name = ? WHERE document_id = ?', ['ok', $unlocked->id]));
// listener: u vystaveného nezamčeného dokladu nejde změnit číslo
$em = $freshEm();
$doc = $em->find(Document::class, $unlocked->id);
\assert($doc instanceof Document);
(new ReflectionProperty(Document::class, 'number'))->setValue($doc, '2699999999');
Assert::exception(fn() => $em->flush(), DocumentNotEditable::class);
Assert::same('Vývoj', $conn->fetchOne('SELECT name FROM document_item WHERE document_id = ?', [$invoice->id]));
