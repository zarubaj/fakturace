<?php

/**
 * Překlady: v Latte šablonách není text mimo {_…}; každý klíč použitý v kódu a každý chybový kód
 * ze služeb (DomainError, ValidationFailed, FieldError) má text ve slovníku cs.
 */

declare(strict_types=1);

use Nette\Localization\Translator;
use Nette\Utils\Finder;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$root = dirname(__DIR__, 2);
$configurator = App\Bootstrap::boot();
$configurator->setDebugMode(false);
$configurator->setTempDirectory($root . '/tests/temp/translation');
$translator = $configurator->createContainer()->getByType(Translator::class);
$exists = static fn(string $key): bool => $translator->translate($key) !== $key;

// 1) nepřeložený text v šablonách
$untranslated = [];
foreach (Finder::findFiles('*.latte')->from($root . '/app') as $file) {
	$source = (string) file_get_contents((string) $file);
	$source = (string) preg_replace(['~\{\*.*?\*\}~s', '~<(script|style)\b.*?</\1>~s', '~<pre\b.*?</pre>~s'], '', $source);
	// atributy s textem pro uživatele musí jít přes translátor
	if (preg_match_all('~\b(placeholder|title|aria-label|alt)="([^"{]*\p{L}[^"]*)"~u', $source, $m)) {
		foreach ($m[2] as $text) {
			$untranslated[] = basename((string) $file) . ": atribut \"$text\"";
		}
	}
	$text = (string) preg_replace(['~=\s*"[^"]*"~s', "~=\\s*'[^']*'~s", '~\{(?:[^{}]|(?R))*\}~s', '~<[^>]*>~s'], ' ', $source);
	foreach (preg_split('~\R~', $text) ?: [] as $line) {
		$line = trim(html_entity_decode($line));
		if (preg_match('~\p{L}{2,}~u', $line)) {
			$untranslated[] = basename((string) $file) . ": $line";
		}
	}
}
if ($untranslated !== []) {
	Assert::fail("Nepřeložený text:\n" . implode("\n", $untranslated));
}

// 2) použité klíče existují
$missing = [];
$files = [...Finder::findFiles('*.php', '*.latte')->from($root . '/app')];
foreach ($files as $file) {
	$source = (string) file_get_contents((string) $file);
	preg_match_all("~['\"]((?:ui|pdf|validation|errors|mcp)\\.[a-z0-9_.:]+)['\"]~", $source, $m);
	foreach ($m[1] as $key) {
		if (!str_ends_with($key, '.') && !$exists($key)) {
			$missing[] = basename((string) $file) . ": $key";
		}
	}
	// chybové kódy služeb → errors.<kód> (s tečkou) nebo validation.<kód>
	preg_match_all("~new (?:DomainError|InvalidNumberFormat|DocumentNotEditable|Forbidden|NotFound)\\(\\s*'([a-z_.]+)'~", $source, $m1);
	preg_match_all("~(?:ValidationFailed::field|new FieldError)\\(\\s*[^,]+,\\s*'([a-z_.]+)'~", $source, $m2);
	$m = [1 => [...$m1[1], ...$m2[1]]];
	foreach ($m[1] as $code) {
		$key = str_contains($code, '.') ? "errors.$code" : "validation.$code";
		if (!$exists($key)) {
			$missing[] = basename((string) $file) . ": $key";
		}
	}
}
// dynamické klíče: audit, stavy, scopes, popisy toolů
foreach (['document.draft_created', 'document.issued', 'document.cancelled', 'payment.recorded', 'payment.deleted', 'tax_profile.saved', 'tax_year.recalculated'] as $action) {
	$exists("ui.audit.$action") || $missing[] = "ui.audit.$action";
}
foreach (App\Application\OAuth\OAuthAdministration::Scopes as $scope) {
	$exists("ui.oauth.scopes.$scope") || $missing[] = "ui.oauth.scopes.$scope";
}
// daňový přehled: kroky rozpisu, limity, poměrně rozpočítané hodnoty, názvy parametrů
foreach (['income', 'expenses', 'profit', 'other_income', 'tax_base_gross', 'deduction_mortgage', 'deduction_retirement', 'deductions', 'tax_base',
	'tax', 'credit_taxpayer', 'child_benefit', 'child_credit', 'child_bonus', 'withheld_tax', 'tax_final', 'social_minimum', 'social_none',
	'social_side_threshold', 'social_below_threshold', 'social_base', 'social', 'health_minimum', 'health_base', 'health', 'net_income'] as $step) {
	$exists("ui.tax.step.$step") || $missing[] = "ui.tax.step.$step";
}
foreach (['vat_turnover', 'vat_turnover_immediate', 'social_side_threshold', 'flat_expense_cap', 'tax_high_threshold', 'social_max_base', 'child_bonus_income', 'accounting_micro', 'accounting_small'] as $limit) {
	$exists("ui.tax.limit.$limit.title") && $exists("ui.tax.limit.$limit.consequence") || $missing[] = "ui.tax.limit.$limit";
}
foreach (['credit.taxpayer', 'credit.children', 'child_bonus_min_income', 'deduction.mortgage', 'deduction.retirement', 'other_income', 'social.minimum', 'health.minimum'] as $code) {
	$exists("ui.tax.prorated.$code") || $missing[] = "ui.tax.prorated.$code";
}
foreach ([...App\Model\Legislation\LegislationSnapshot::IndividualKeys, ...App\Model\Legislation\LegislationSnapshot::EntityKeys,
	...App\Model\Legislation\LegislationSnapshot::SharedKeys, ...App\Model\Legislation\LegislationSnapshot::MonthlyKeys] as $key) {
	$exists('ui.tax.parameter_names.' . str_replace('.', '_', $key)) || $missing[] = "ui.tax.parameter_names.$key";
}
for ($m = 1; $m <= 12; $m++) {
	$exists("ui.tax.months.$m") || $missing[] = "ui.tax.months.$m";
}
foreach (['none', 'whole_currency'] as $r) {
	$exists("ui.payment_method.roundings.$r") || $missing[] = $r;
}
if ($missing !== []) {
	Assert::fail("Chybí ve slovníku:\n" . implode("\n", array_unique($missing)));
}
Assert::true(true);
