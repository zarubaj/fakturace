<?php

/** Kategorie příjmů a výdajů: výchozí sada, skupiny s děděním směru a režimu, mazání, scopes, izolace tenantu. */

declare(strict_types=1);

use App\Application\Finance\DeleteCategoryHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Finance\SaveCategoryHandler;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');

$a = $s->newTenant('Firma A');
$b = $s->newTenant('Firma B');
$list = $s->get(ListCategoriesQuery::class);
$save = $s->get(SaveCategoryHandler::class);
$delete = $s->get(DeleteCategoryHandler::class);

// výchozí sada při založení firmy (18 systémových, plochá)
$all = $list->handle($a);
Assert::count(18, $all);
Assert::same('services_sale', $all[0]->code);
Assert::true($all[0]->isSystem && $all[0]->assignable);
$codes = array_column(array_map(fn($c) => $c->toArray(), $all), 'taxTreatment', 'code');
Assert::same('non_taxable', $codes['insurance_social']);
Assert::same('personal', $codes['personal_withdrawal']);
Assert::same('transfer', $codes['transfer']);

// filtr směru: příjmy = income + both
$income = array_map(fn($c) => $c->code, $list->handle($a, ['direction' => 'income']));
Assert::same(['services_sale', 'goods_sale', 'other_income', 'personal_deposit', 'insurance_social', 'insurance_health', 'income_tax', 'vat_payment', 'transfer'], $income);

// skupina a podkategorie: podkategorie dědí směr a režim, ve stromu je pod skupinou
$group = $save->handle($a, null, ['name' => 'Kancelář', 'isGroup' => true, 'direction' => 'expense', 'taxTreatment' => 'taxable', 'sortOrder' => 55]);
Assert::false($group->assignable);
$phone = $save->handle($a, null, ['name' => 'Telefon', 'parentId' => $group->id, 'direction' => 'income', 'taxTreatment' => 'personal']);
Assert::same('expense', $phone->direction);
Assert::same('taxable', $phone->taxTreatment);
Assert::same('Kancelář › Telefon', $phone->path);
// stejný název v jiné skupině
$group2 = $save->handle($a, null, ['name' => 'Domácnost', 'isGroup' => true, 'direction' => 'expense', 'taxTreatment' => 'personal', 'sortOrder' => 200]);
$phone2 = $save->handle($a, null, ['name' => 'Telefon', 'parentId' => $group2->id]);
Assert::same('personal', $phone2->taxTreatment);
$ids = array_map(fn($c) => $c->id, $list->handle($a));
Assert::same(array_search($group->id, $ids, true) + 1, array_search($phone->id, $ids, true));

// změna režimu skupiny se propíše do podkategorií
$save->handle($a, $group->id, ['name' => 'Kancelář', 'direction' => 'expense', 'taxTreatment' => 'non_taxable', 'sortOrder' => 55]);
Assert::same('non_taxable', $list->get($a, $phone->id)->taxTreatment);

// systémovou kategorii jde přesunout do skupiny; skupina nejde vnořit; kategorie nemůže být nadřazená
$software = array_values(array_filter($all, fn($c) => $c->code === 'software'))[0];
Assert::same('Kancelář › Software a služby online', $save->handle($a, $software->id, ['name' => $software->name, 'parentId' => $group->id])->path);
Assert::exception(fn() => $save->handle($a, $group2->id, ['name' => 'X', 'parentId' => $group->id]), DomainError::class, 'finance_category.group_nested');
Assert::exception(fn() => $save->handle($a, null, ['name' => 'X', 'parentId' => $phone->id]), DomainError::class, 'finance_category.parent_not_group');

// mazání: systémovou ne, skupinu s podkategoriemi ne, vlastní nepoužitou ano
Assert::exception(fn() => $delete->handle($a, $software->id), DomainError::class, 'finance_category.system');
Assert::exception(fn() => $delete->handle($a, $group2->id), DomainError::class, 'finance_category.in_use');
$delete->handle($a, $phone2->id);
$delete->handle($a, $group2->id);
Assert::count(18 + 2, $list->handle($a));

// izolace tenantu
Assert::exception(fn() => $list->get($b, $phone->id), NotFound::class);
Assert::exception(fn() => $save->handle($b, null, ['name' => 'Y', 'parentId' => $group->id]), NotFound::class);
Assert::exception(fn() => $list->handle($b->withCompany($a->companyId())), NotFound::class);
Assert::exception(fn() => $delete->handle($b, $phone->id), NotFound::class);

// scopes: čtení stačí expenses:read nebo invoices:read, zápis settings:write / expenses:write
$token = fn(array $scopes) => new TenantContext($a->accountId, $a->userId, $a->companyId(), App\Model\Audit\AuditChannel::Api, 'client', $scopes);
Assert::count(20, $list->handle($token(['invoices:read'])));
Assert::exception(fn() => $list->handle($token(['bank:read'])), Forbidden::class);
Assert::exception(fn() => $save->handle($token(['expenses:read']), null, ['name' => 'Z']), Forbidden::class);
Assert::same('Z', $save->handle($token(['expenses:write']), null, ['name' => 'Z'])->name);
