<?php

/** Ostatní platby: ruční zařazení pohybu do kategorie, pravidla plateb (podmínky, priorita, import), převod mezi vlastními účty. */

declare(strict_types=1);

use App\Application\Bank\CategorizeBankTransactionHandler;
use App\Application\Bank\GetBankTransactionQuery;
use App\Application\Bank\ImportBankStatementHandler;
use App\Application\Bank\ListBankTransactionsQuery;
use App\Application\Bank\PaymentRulesHandler;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Finance\DeleteCategoryHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Finance\SaveCategoryHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 12:00:00');
$ctx = $s->newTenant('Jana Testovací', bankAccount: false);
$other = $s->newTenant('Jiná firma');
$main = $s->bankAccount($ctx); // 670100-2212345678/6210
$savings = $s->get(SaveBankAccountHandler::class)->handle($ctx, null, ['name' => 'Spořicí', 'accountNumber' => '2900692638', 'bankCode' => '2010'])->id;
$cat = [];
foreach ($s->get(ListCategoriesQuery::class)->handle($ctx) as $c) {
	$cat[(string) $c->code] = $c->id;
}
$rules = $s->get(PaymentRulesHandler::class);
$categorize = $s->get(CategorizeBankTransactionHandler::class);
$detail = static fn(int $id) => $s->get(GetBankTransactionQuery::class)->handle($ctx, $id)->transaction;

// ruční zařazení: osobní výběr; příjmová kategorie na výdaj nejde; zrušení
$atm = $s->bankTransaction($ctx, $main, '2026-03-02', '-2000.00', null, null, null, 'VÝBĚR Z BANKOMATU PRAHA');
$t = $categorize->handle($ctx, $atm, ['categoryId' => $cat['personal_withdrawal'], 'note' => 'hotovost'])->transaction;
Assert::same(['categorized', 'Osobní výběr', 'hotovost'], [$t->matchStatus, $t->categoryName, $t->note]);
Assert::exception(fn() => $categorize->handle($ctx, $atm, ['categoryId' => $cat['services_sale']]), DomainError::class, 'finance_category.direction_mismatch');
Assert::same('unmatched', $categorize->handle($ctx, $atm, [])->transaction->matchStatus);
Assert::exception(fn() => $categorize->handle($ctx, $atm, ['categoryId' => 999999]), ValidationFailed::class);

// pravidla: FÚ předčíslí 721 → daň z příjmů; text bez diakritiky → osobní výběr; priorita
$tax = $rules->save($ctx, null, ['name' => 'Daň z příjmů – FÚ', 'categoryId' => $cat['income_tax'], 'direction' => 'out', 'counterpartyAccount' => '721-*', 'counterpartyBankCode' => '0710', 'priority' => 10]);
$rules->save($ctx, null, ['name' => 'Bankomat', 'categoryId' => $cat['personal_withdrawal'], 'direction' => 'out', 'messageContains' => 'vyber z bankomatu', 'priority' => 20]);
$rules->save($ctx, null, ['name' => 'Malé výdaje', 'categoryId' => $cat['bank_fees'], 'direction' => 'out', 'amountTo' => '50', 'priority' => 30]);
Assert::exception(fn() => $rules->save($ctx, null, ['name' => 'Bez podmínky', 'categoryId' => $cat['bank_fees']]), DomainError::class, 'payment_rule.no_condition');
$taxTx = $s->bankTransaction($ctx, $main, '2026-03-15', '-12500.00', '1234567890', '721-77628111', '0710');
$fee = $s->bankTransaction($ctx, $main, '2026-03-31', '-29.00', null, null, null, 'Poplatek za vedení účtu');
$incoming = $s->bankTransaction($ctx, $main, '2026-03-20', '29.00');
$result = $rules->apply($ctx);
Assert::same(3, $result->matchedCount); // bankomat, daň, poplatek; příchozí 29 Kč (pravidlo jen out) ne
Assert::same(['Daň z příjmů', 'Daň z příjmů – FÚ'], [$detail($taxTx)->categoryName, $detail($taxTx)->paymentRuleName]);
Assert::same('Osobní výběr', $detail($atm)->categoryName);
Assert::same('Bankovní poplatky', $detail($fee)->categoryName);
Assert::same('unmatched', $detail($incoming)->matchStatus);
Assert::same(1, $rules->get($ctx, $tax->id)->appliedCount);
Assert::same(1, $s->get(ListBankTransactionsQuery::class)->handle($ctx, ['status' => 'unmatched'])->total);

// převod mezi vlastními účty: protipohyb ±2 dny na druhém účtu se zařadí a propojí
$out = $s->bankTransaction($ctx, $main, '2026-03-05', '-5000.00', null, '2900692638', '2010');
$in = $s->bankTransaction($ctx, $savings, '2026-03-06', '5000.00', null, '670100-2212345678', '6210');
$t = $categorize->handle($ctx, $out, ['categoryId' => $cat['transfer']])->transaction;
Assert::same($in, $t->counterpartTransactionId);
Assert::same(['categorized', 'Převod mezi vlastními účty', $out], [$detail($in)->matchStatus, $detail($in)->categoryName, $detail($in)->counterpartTransactionId]);
// zrušení zařazení převodu zruší i protipohyb
$categorize->handle($ctx, $out, []);
Assert::same('unmatched', $detail($in)->matchStatus);

// pravidla se použijí i při importu výpisu (pohyby bez dokladu)
$rules->save($ctx, null, ['name' => 'Režie', 'categoryId' => $cat['overhead'], 'direction' => 'out', 'amountFrom' => '1000', 'amountTo' => '2000', 'bankAccountId' => $main]);
$file = base64_encode((string) file_get_contents(__DIR__ . '/../Fixtures/bank/abo-mbank.gpc'));
$import = $s->get(ImportBankStatementHandler::class)->handle($ctx, ['content' => $file, 'filename' => 'vypis.gpc', 'bankAccountId' => $main]);
Assert::same([5, 1], [$import->importedCount, $import->categorizedCount]); // odchozí 1 250,50 Kč → Provozní režie

// vratka daně (příchozí) se zařadí stejnou kategorií – daň a pojistné jsou příjem i výdaj
$refundRule = $rules->save($ctx, null, ['name' => 'Daň – platba i vratka', 'categoryId' => $cat['income_tax'], 'counterpartyAccount' => '721-77628111', 'counterpartyBankCode' => '0710', 'variableSymbol' => '1234567890']);
Assert::same(['any', 'both'], [$refundRule->direction, $refundRule->categoryDirection]);
$refund = $s->bankTransaction($ctx, $main, '2026-03-16', '3400.00', '1234567890', '721-77628111', '0710');
$rules->apply($ctx);
Assert::same(['categorized', 'Daň z příjmů'], [$detail($refund)->matchStatus, $detail($refund)->categoryName]);

// výdajová kategorie na příchozí pohyb: nezařadí se a výsledek to řekne; druhé pravidlo (vklad) ho zařadí
$deposit = $s->bankTransaction($ctx, $main, '2026-03-17', '7000.00', null, '670100-2205000001', '6210');
$personal = ['counterpartyAccount' => '670100-2205000001', 'counterpartyBankCode' => '6210'];
$rules->save($ctx, null, ['name' => 'Osobní účet – výběr', 'categoryId' => $cat['personal_withdrawal']] + $personal);
$result = $rules->apply($ctx);
Assert::same([0, 1, ['Osobní účet – výběr']], [$result->matchedCount, $result->skippedCount, $result->skippedRules]);
Assert::same('unmatched', $detail($deposit)->matchStatus);
$rules->save($ctx, null, ['name' => 'Osobní účet – vklad', 'categoryId' => $cat['personal_deposit'], 'direction' => 'in', 'priority' => 5] + $personal);
$result = $rules->apply($ctx);
Assert::same([1, 0, []], [$result->matchedCount, $result->skippedCount, $result->skippedRules]);
Assert::same('Osobní vklad', $detail($deposit)->categoryName);

// směr pravidla proti směru kategorie nejde uložit
foreach ([['in', 'personal_withdrawal'], ['out', 'personal_deposit']] as [$direction, $code]) {
	Assert::exception(fn() => $rules->save($ctx, null, ['name' => 'Nesmysl', 'categoryId' => $cat[$code], 'direction' => $direction] + $personal), DomainError::class, 'payment_rule.direction_mismatch');
}

// použitou kategorii nejde smazat; izolace tenantu
$own = $s->get(SaveCategoryHandler::class)->handle($ctx, null, ['name' => 'Moje', 'direction' => 'expense']);
$rules->save($ctx, null, ['name' => 'Moje', 'categoryId' => $own->id, 'messageContains' => 'xyz']);
Assert::exception(fn() => $s->get(DeleteCategoryHandler::class)->handle($ctx, $own->id), DomainError::class, 'finance_category.in_use');
Assert::exception(fn() => $rules->get($other, $tax->id), NotFound::class);
Assert::exception(fn() => $categorize->handle($other, $atm, []), NotFound::class);
Assert::exception(fn() => $rules->save($ctx, null, ['name' => 'Cizí', 'categoryId' => $s->get(ListCategoriesQuery::class)->handle($other)[0]->id, 'messageContains' => 'x']), ValidationFailed::class);
