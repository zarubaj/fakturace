<?php

/** Kategorie na vydané faktuře: výchozí z firmy, položky, směr, změna na zamčené faktuře (listener i trigger). */

declare(strict_types=1);

use App\Application\Finance\DeleteCategoryHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Finance\SaveCategoryDefaultsHandler;
use App\Application\Finance\SaveCategoryHandler;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\UpdateCategoriesHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');
$ctx = $s->newTenant();
$other = $s->newTenant('Cizí firma');
$byCode = [];
foreach ($s->get(ListCategoriesQuery::class)->handle($ctx) as $c) {
	$byCode[$c->code ?? $c->name] = $c;
}

// koncept bez categoryId dostane výchozí kategorii firmy (Prodej služeb); položka vlastní kategorii
$draft = $s->draft($ctx, ['items' => [
	['name' => 'Vývoj', 'quantity' => '1', 'unitPrice' => '1000'],
	['name' => 'Zboží', 'quantity' => '1', 'unitPrice' => '500', 'categoryId' => $byCode['goods_sale']->id],
]]);
Assert::same($byCode['services_sale']->id, $draft->categoryId);
Assert::same('Prodej služeb', $draft->categoryName);
Assert::null($draft->items[0]->categoryId);
Assert::same('Prodej zboží', $draft->items[1]->categoryName);

// změna výchozí kategorie firmy
$s->get(SaveCategoryDefaultsHandler::class)->handle($ctx, ['defaultIncomeCategoryId' => $byCode['other_income']->id, 'defaultExpenseCategoryId' => $byCode['software']->id]);
Assert::same($byCode['other_income']->id, $s->draft($ctx)->categoryId);
Assert::exception(fn() => $s->get(SaveCategoryDefaultsHandler::class)->handle($ctx, ['defaultIncomeCategoryId' => $byCode['software']->id]), DomainError::class, 'finance_category.direction_mismatch');

// výdajová kategorie na vydané faktuře nejde, cizí kategorie je chyba pole, skupina nejde
Assert::exception(fn() => $s->draft($ctx, ['categoryId' => $byCode['software']->id]), DomainError::class, 'finance_category.direction_mismatch');
$foreign = $s->get(ListCategoriesQuery::class)->handle($other)[0];
$e = Assert::exception(fn() => $s->draft($ctx, ['categoryId' => $foreign->id]), ValidationFailed::class);
Assert::same('categoryId', $e->errors[0]->field);
$group = $s->get(SaveCategoryHandler::class)->handle($ctx, null, ['name' => 'Příjmy', 'isGroup' => true, 'direction' => 'income']);
Assert::exception(fn() => $s->draft($ctx, ['categoryId' => $group->id]), DomainError::class, 'finance_category.not_assignable');

// odeslaná (zamčená) faktura: kategorie hlavičky i položky jde změnit, obsah ne
$invoice = $s->issued($ctx, ['items' => [
	['name' => 'A', 'quantity' => '1', 'unitPrice' => '100'],
	['name' => 'B', 'quantity' => '1', 'unitPrice' => '200'],
]]);
$s->get(MarkInvoiceSentHandler::class)->handle($ctx, $invoice->id);
$updated = $s->get(UpdateCategoriesHandler::class)->handle($ctx, $invoice->id, [
	'categoryId' => $byCode['goods_sale']->id,
	'items' => [['position' => 2, 'categoryId' => $byCode['services_sale']->id]],
]);
Assert::same('Prodej zboží', $updated->categoryName);
Assert::null($updated->items[0]->categoryId);
Assert::same('Prodej služeb', $updated->items[1]->categoryName);
Assert::same($invoice->contentHash, $updated->contentHash);
Assert::exception(fn() => $s->get(UpdateCategoriesHandler::class)->handle($ctx, $invoice->id, ['items' => [['position' => 9, 'categoryId' => null]]]), ValidationFailed::class);
Assert::exception(fn() => $s->get(UpdateInvoiceHandler::class)->handle($ctx, $invoice->id, ['customer' => ['name' => 'X'], 'items' => [['name' => 'C', 'unitPrice' => '1']]]), DomainError::class);

// trigger v DB: na zamčeném dokladu projde změna jen category_id, jiná změna položky ne
$db = $s->get(Doctrine\DBAL\Connection::class);
$itemId = (int) $db->fetchOne('SELECT id FROM document_item WHERE document_id = ? AND position = 1', [$invoice->id]);
$db->executeStatement('UPDATE document_item SET category_id = ? WHERE id = ?', [$byCode['other_income']->id, $itemId]);
Assert::exception(fn() => $db->executeStatement('UPDATE document_item SET name = ? WHERE id = ?', ['Změna', $itemId]), Doctrine\DBAL\Exception::class);

// deaktivovaná kategorie zůstane na upravované faktuře, na nové ne
$cat = $byCode['goods_sale'];
$s->get(SaveCategoryHandler::class)->handle($ctx, $cat->id, ['name' => $cat->name, 'direction' => 'income', 'active' => false, 'sortOrder' => $cat->sortOrder]);
$s->get(UpdateCategoriesHandler::class)->handle($ctx, $draft->id, ['categoryId' => $byCode['services_sale']->id]);
Assert::same('Prodej zboží', $s->get(UpdateInvoiceHandler::class)->handle($ctx, $draft->id, [
	'customer' => ['name' => 'Y'],
	'items' => [['name' => 'Zboží', 'unitPrice' => '500', 'categoryId' => $cat->id]],
])->items[0]->categoryName);
Assert::exception(fn() => $s->draft($ctx, ['categoryId' => $cat->id]), DomainError::class, 'finance_category.not_assignable');

// použitou kategorii nejde smazat
$own = $s->get(SaveCategoryHandler::class)->handle($ctx, null, ['name' => 'Licence', 'direction' => 'income']);
$s->draft($ctx, ['categoryId' => $own->id]);
Assert::exception(fn() => $s->get(DeleteCategoryHandler::class)->handle($ctx, $own->id), DomainError::class, 'finance_category.in_use');
