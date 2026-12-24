import { expect, test } from '@playwright/test';
import { createDraft, issueFromEditor, registerWithBank } from '../support/app';

// Daňový přehled (pevný čas 1. 3. 2026 → probíhající rok, m = 3): příjmy z plateb a limity bez profilu,
// profil → výsledek s poměrným rozpočtem, vedlejší činnost, odhad za celý rok, parametry roku, rok bez parametrů.
test('daňový přehled: příjmy, limity, profil, výsledek, vedlejší činnost, odhad a parametry', async ({ page }) => {
	await registerWithBank(page, 'Eva Daňová');

	// bez faktur a profilu
	await page.getByTestId('menu-tax').click();
	await expect(page.getByRole('heading', { name: 'Daňový přehled' })).toBeVisible();
	await expect(page.getByTestId('year-state')).toHaveText('Probíhající rok – stav k 1. 3. 2026 (3/12)');
	await expect(page.getByTestId('tax-income')).toHaveText(/^0\s*Kč$/);
	await expect(page.getByTestId('profile-missing')).toBeVisible();
	await expect(page.getByTestId('tax-result')).toHaveCount(0);
	await expect(page.getByTestId('limit-vat_turnover')).toContainText(/chybí 2\s000\s000\s*Kč/);
	await expect(page.getByTestId('tax-disclaimer')).toContainText('Orientační výpočet');

	// faktura 120 000 Kč zaplacená dnes
	await createDraft(page, 'Klient s.r.o.', [{ name: 'Vývoj', quantity: '100', unitPrice: '1 200' }]);
	await issueFromEditor(page, '2611000001');
	await page.getByTestId('add-payment').click();
	await page.locator('#payment-dialog').getByLabel('Částka').fill('120000');
	await page.locator('#payment-dialog').getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('zaplaceno');

	// příjmy a obrat bez profilu
	await page.goto('/dane');
	await expect(page.getByTestId('tax-income')).toHaveText(/^120\s000\s*Kč$/);
	await expect(page.getByTestId('tax-turnover')).toHaveText(/120\s000\s*Kč/);
	await expect(page.getByTestId('limit-vat_turnover')).toHaveAttribute('data-status', 'ok');
	await expect(page.getByTestId('limit-vat_turnover')).toContainText(/chybí 1\s880\s000\s*Kč/);

	// profil: 1 dítě, celý rok hlavní → výsledek s poměrným rozpočtem (3/12)
	const form = page.getByTestId('profile-form');
	await form.getByLabel('Počet dětí').fill('1');
	await expect(form).toContainText(/Odečte se nejvýše 150\s000\s*Kč/);
	await form.getByTestId('profile-save').click();
	await expect(page.getByText('Daňový profil je uložený.')).toBeVisible();
	const result = page.getByTestId('tax-result');
	// zisk 48 000 → daň 7 200 − sleva 7 710 → 0; zvýhodnění 15 204 × 3/12 = 3 801 jako bonus
	await expect(result.getByTestId('result-tax')).toHaveText(/^−3\s801\s*Kč$/);
	await expect(result.getByTestId('result-social')).toHaveText(/^15\s014\s*Kč$/);
	await expect(result.getByTestId('result-health')).toHaveText(/^9\s916\s*Kč$/);
	await expect(result.getByTestId('result-net')).toHaveText(/^98\s871\s*Kč$/);
	await expect(result.getByTestId('prorated-note')).toContainText('sleva na poplatníka');
	await expect(result.getByTestId('breakdown').locator('[data-step="expenses"]')).toContainText(/min\(120\s000\s*Kč × 60\s%; 1\s200\s000\s*Kč\)/);
	await expect(page.getByTestId('limit-child_bonus_income')).toHaveAttribute('data-status', 'reached');
	await expect(page.getByTestId('profile-summary')).toBeVisible();
	await expect(page.getByTestId('profile-form')).toBeHidden();

	// vedlejší činnost celý rok: bez důvodu chyba, s důvodem minimum 3 × 5 387 a ZP bez minima
	await page.getByTestId('profile-edit').click();
	await form.getByTestId('activity-all-side').click();
	await expect(form.getByTestId('month-chip-1')).toHaveAttribute('data-state', 'side');
	await form.getByTestId('profile-save').click();
	await expect(form).toContainText('U vedlejší činnosti vyberte její důvod.');
	await form.getByLabel('Důvod vedlejší činnosti').selectOption({ label: 'zaměstnání' });
	await form.getByTestId('profile-save').click();
	await expect(page.getByText('Daňový profil je uložený.')).toBeVisible();
	await expect(result.getByTestId('result-social')).toHaveText(/^7\s709\s*Kč$/);
	await expect(result.getByTestId('result-health')).toHaveText(/^3\s240\s*Kč$/);
	await expect(page.getByTestId('limit-social_side_threshold')).toContainText(/48\s000\s*Kč \/ 29\s380\s*Kč/);
	await expect(page.getByTestId('limit-social_side_threshold')).toHaveAttribute('data-status', 'exceeded');
	await expect(page.getByTestId('limit-social_max_base')).toHaveCount(0);

	// čip měsíce přepíná hlavní → vedlejší → žádná, ostatní příjmy přes multiplier
	await page.getByTestId('profile-edit').click();
	await form.getByTestId('activity-all-main').click();
	await form.getByTestId('month-chip-12').click();
	await expect(form.getByTestId('month-chip-12')).toHaveAttribute('data-state', 'side');
	await form.getByTestId('month-chip-12').click();
	await expect(form.getByTestId('month-chip-12')).toHaveAttribute('data-state', 'none');
	await form.getByTestId('other-income-add').click();
	await expect(form.getByTestId('other-income-row')).toHaveCount(1);
	const row = form.getByTestId('other-income-row');
	await row.getByLabel('Druh').selectOption({ label: '§ 10 ostatní' });
	await row.getByLabel('Popis').fill('Pronájem');
	await row.getByLabel('Příjem za rok').fill('40 000');
	await form.getByTestId('profile-save').click();
	await expect(page.getByText('Daňový profil je uložený.')).toBeVisible();
	await expect(page.getByTestId('profile-summary')).toContainText('Pronájem');
	// § 10 40 000 × 3/12 = 10 000 do základu
	await expect(result.getByTestId('breakdown').locator('[data-step="tax_base_gross"]')).toContainText(/58\s000\s*Kč/);

	// odhad za celý rok: příjmy 120 000 / 3 × 12
	await page.getByTestId('projection-toggle').click();
	await expect(page.getByTestId('projection-badge')).toBeVisible();
	await expect(result.getByTestId('breakdown').locator('[data-step="income"]')).toContainText(/480\s000\s*Kč/);
	await expect(page.getByTestId('tax-income')).toHaveText(/^120\s000\s*Kč$/);
	await page.getByTestId('projection-toggle').click();
	await expect(page.getByTestId('projection-badge')).toHaveCount(0);

	// stav ke konci února (m = 2): platba z března se nepočítá
	await page.getByTestId('as-of').selectOption({ label: 'konec měsíce (28. 2. 2026)' });
	await expect(page.getByTestId('year-state')).toHaveText('Probíhající rok – stav k 28. 2. 2026 (2/12)');
	await expect(page.getByTestId('tax-income')).toHaveText(/^0\s*Kč$/);

	// parametry roku se zdroji
	await page.getByTestId('parameters-button').click();
	const dialog = page.locator('#parameters-dialog');
	await expect(dialog).toBeVisible();
	await expect(dialog.getByTestId('parameters-table')).toContainText('zákon č. 90/2026 Sb.');
	await expect(dialog.getByTestId('parameters-table')).toContainText('social.min_base_main');
	await dialog.getByRole('button', { name: 'Zavřít' }).click();

	// rok bez legislativních parametrů
	await page.goto('/dane/2024');
	await expect(page.getByTestId('year-state')).toHaveText('Uzavřený rok');
	await expect(page.getByTestId('missing-parameters')).toContainText('Chybí legislativní parametry pro rok 2024.');
	await expect(page.getByTestId('tax-limits')).toHaveCount(0);
});

// Právnická osoba: přehled jen s fakturovanými výnosy (podle data plnění), uhrazeno, limity DPH a účetní jednotky
// a informačními parametry roku – bez profilu, výpočtu daně a pojistného OSVČ. Návrat na fyzickou osobu vrátí přehled OSVČ.
test('daňový přehled právnické osoby: výnosy, limity a informační parametry bez výpočtu', async ({ page }) => {
	await registerWithBank(page, 'Daňová s.r.o.');
	await page.goto('/nastaveni/firma');
	await expect(page.getByText('Určuje podobu Daňového přehledu')).toBeVisible();
	await page.getByLabel('Právní forma').selectOption({ label: 'Právnická osoba' });
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByLabel('Právní forma')).toHaveValue('legal_entity');

	// faktura 120 000 Kč vystavená dnes, zatím nezaplacená
	await createDraft(page, 'Klient s.r.o.', [{ name: 'Vývoj', quantity: '100', unitPrice: '1 200' }]);
	await issueFromEditor(page, '2611000001');

	await page.getByTestId('menu-tax').click();
	await expect(page.getByTestId('legal-form')).toHaveText('Právnická osoba');
	await expect(page.getByTestId('tax-revenue')).toHaveText(/^120\s000\s*Kč$/);
	await expect(page.getByTestId('tax-income')).toHaveText(/^0\s*Kč$/);
	await expect(page.getByTestId('limit-vat_turnover')).toContainText(/chybí 1\s880\s000\s*Kč/);
	await expect(page.getByTestId('limit-accounting_micro')).toContainText(/120\s000\s*Kč \/ 22\s000\s000\s*Kč/);
	await expect(page.getByTestId('limit-accounting_small')).toHaveCount(0);
	await expect(page.getByTestId('limit-flat_expense_cap')).toHaveCount(0);
	await expect(page.getByTestId('entity-info-tax_rate')).toContainText('21 %');
	await expect(page.getByTestId('entity-info-dividend')).toContainText('15 %');
	await expect(page.getByTestId('entity-info-advance')).toContainText(/do 30\s000\s*Kč daně bez záloh/);
	await expect(page.getByTestId('entity-info-accounting')).toContainText(/obrat do 22\s000\s000\s*Kč/);
	await expect(page.getByTestId('tax-profile')).toHaveCount(0);
	await expect(page.getByTestId('tax-result')).toHaveCount(0);
	await expect(page.getByTestId('tax-disclaimer')).toContainText('zpracovává účetnictví');

	// odhad za celý rok: limity z výnosů 120 000 / 3 × 12 = 480 000
	await page.getByTestId('projection-toggle').click();
	await expect(page.getByTestId('projection-note')).toContainText('výnosy za 3 měs.');
	await expect(page.getByTestId('limit-vat_turnover')).toContainText(/480\s000\s*Kč \/ 2\s000\s000\s*Kč/);
	await page.getByTestId('projection-toggle').click();

	// parametry roku jen právnické osoby
	await page.getByTestId('parameters-button').click();
	const table = page.locator('#parameters-dialog').getByTestId('parameters-table');
	await expect(table).toContainText('corporate.tax_rate');
	await expect(table).toContainText('accounting.micro');
	await expect(table).toContainText('vat.turnover_limit');
	await expect(table).not.toContainText('social.min_base_main');
	await page.locator('#parameters-dialog').getByRole('button', { name: 'Zavřít' }).click();

	// zpět na fyzickou osobu → přehled OSVČ s profilem
	await page.goto('/nastaveni/firma');
	await page.getByLabel('Právní forma').selectOption({ label: 'Fyzická osoba' });
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByLabel('Právní forma')).toHaveValue('individual');
	await page.goto('/dane');
	await expect(page.getByTestId('legal-form')).toHaveText('Fyzická osoba (OSVČ)');
	await expect(page.getByTestId('tax-profile')).toBeVisible();
	await expect(page.getByTestId('tax-turnover')).toHaveText(/120\s000\s*Kč/);
});
