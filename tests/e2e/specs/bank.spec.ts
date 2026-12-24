import { expect, test } from '@playwright/test';
import path from 'node:path';
import { createDraft, issueFromEditor, registerWithBank } from '../support/app';

// fiktivní výpis ABO (kopie tests/Fixtures/bank/abo-mbank.gpc): 5 pohybů na účtu 670100-2212345678/6210
const statement = path.resolve('fixtures/abo-mbank.gpc'); // cwd = tests/e2e

// Banka: zapnutí párování u účtu, import výpisu ABO s automatickým spárováním (VS + přesná částka),
// filtr nespárovaných, ruční přiřazení z kandidátů, platba z výpisu na faktuře, opakovaný import, ignorování.
test('banka: import výpisu ABO, automatické a ruční párování, duplicity, ignorování', async ({ page }) => {
	await registerWithBank(page, 'Kvído Bankový');

	// párování u účtu
	await page.goto('/nastaveni/ucty');
	await page.getByRole('link', { name: 'mBank' }).click();
	await page.getByLabel('Automaticky párovat platby z výpisů').check();
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.locator('table')).toContainText('párování');

	// dvě faktury po 10 000 Kč (VS 2611000001, 2611000002)
	for (const number of ['2611000001', '2611000002']) {
		await createDraft(page, 'Klient s.r.o.', [{ name: 'Vývoj', quantity: '10', unitPrice: '1000' }]);
		await issueFromEditor(page, number);
	}

	// prázdná banka → import
	await page.getByTestId('menu-bank').click();
	await expect(page.getByRole('heading', { name: 'Banka', exact: true })).toBeVisible();
	await expect(page.getByText('Zatím tu nejsou žádné pohyby.')).toBeVisible();
	await page.getByTestId('bank-import').click();
	const dialog = page.locator('#import-dialog');
	await dialog.getByLabel('Soubor výpisu').setInputFiles(statement);
	await dialog.getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByText('Výpis je importovaný: nových pohybů 5, duplicitních 0, automaticky spárovaných 1, zařazených pravidly 0.')).toBeVisible();

	const rows = page.getByTestId('bank-transaction');
	await expect(rows).toHaveCount(5);
	await expect(page.getByText('Zobrazeny jsou jen pohyby z vybraného importu.')).toBeVisible();
	await expect(page.locator('[data-testid="bank-transaction"][data-vs="2611000001"] [data-status]')).toHaveText('spárováno');
	await expect(page.locator('[data-testid="bank-transaction"][data-vs="2611000001"]')).toContainText('Faktura 2611000001 – díky, Kvído');
	await expect(rows.filter({ hasText: 'ODCHOZÍ PLATBA' })).toContainText(/−1\s250,50\s*Kč/);
	await expect(page.getByTestId('bank-import-counts')).toHaveText('nové 5, duplicitní 0, spárované 1');

	// filtr nespárovaných
	await page.getByRole('link', { name: 'Zobrazit vše' }).click();
	await page.getByTestId('bank-filter-status').selectOption({ label: 'nespárováno' });
	await expect(rows).toHaveCount(4); // i odchozí platba – páruje se s přijatými doklady

	// ruční přiřazení: částečná platba 4 000 Kč s VS 2611000002
	await page.locator('[data-testid="bank-transaction"][data-vs="2611000002"] a').first().click();
	await expect(page.getByTestId('bank-detail-amount')).toHaveText(/4\s000,00\s*Kč/);
	const candidate = page.getByTestId('bank-candidate').first();
	await expect(candidate).toContainText('2611000002');
	await expect(candidate).toContainText('VS');
	await candidate.getByTestId('bank-assign-candidate').click();
	await expect(page.getByText('Platba je přiřazená k faktuře (pohyb: spárováno).')).toBeVisible();
	await expect(page.getByTestId('bank-detail-status')).toHaveText('spárováno');
	await page.getByTestId('bank-payments').getByRole('link', { name: '2611000002' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('částečně');
	await expect(page.getByTestId('payment-from-bank')).toBeVisible();
	await expect(page.getByTestId('invoice-remaining')).toHaveText(/6\s000,00\s*Kč/);

	// první faktura je zaplacená automaticky
	await page.goto('/faktury');
	await expect(page.getByRole('row').filter({ hasText: '2611000001' })).toContainText('zaplaceno');

	// opakovaný import: vše duplicitní
	await page.goto('/banka');
	await page.getByTestId('bank-import').click();
	await dialog.getByLabel('Soubor výpisu').setInputFiles(statement);
	await dialog.getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByText('nových pohybů 0, duplicitních 5, automaticky spárovaných 0, zařazených pravidly 0.')).toBeVisible();

	// ignorování pohybu bez faktury (storno odchozí platby)
	await page.goto('/banka');
	await page.getByRole('link', { name: 'STORNO ODCHOZÍ PLATB' }).click();
	await page.getByTestId('bank-ignore').click();
	await expect(page.getByTestId('bank-detail-status')).toHaveText('nesouvisí');
	await page.getByTestId('bank-unignore').click();
	await expect(page.getByTestId('bank-detail-status')).toHaveText('nespárováno');

	// chybný soubor
	await page.goto('/banka');
	await page.getByTestId('bank-import').click();
	await dialog.getByLabel('Soubor výpisu').setInputFiles({ name: 'vypis.csv', mimeType: 'text/csv', buffer: Buffer.from('Datum;Částka\n1.3.2026;100\n') });
	await dialog.getByRole('button', { name: 'Importovat' }).click();
	await expect(dialog).toBeVisible();
	await expect(dialog).toContainText('Formát souboru se nepodařilo rozpoznat. Podporované formáty: ABO.');
});
