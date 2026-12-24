import { expect, test } from '@playwright/test';
import { registerWithBank } from '../support/app';

// Chyba, kterou pozná až server, se musí po AJAX odeslání zobrazit u formuláře a rozepsané hodnoty zůstat.
test('serverové chyby AJAX formulářů: import dokladů a šablona e-mailu', async ({ page }) => {
	await registerWithBank(page, 'Eva Chybová');

	// import: prázdný soubor
	await page.goto('/faktury');
	await page.getByTestId('migrate-link').click();
	await page.getByLabel('Soubory dokladů').setInputFiles({ name: 'prazdny.isdoc', mimeType: 'application/xml', buffer: Buffer.alloc(0) });
	await page.getByRole('button', { name: 'Zkontrolovat' }).click();
	await expect(page.getByTestId('import-form').locator('.field-error')).toHaveText('Vyplňte prosím toto pole.');

	// šablona: neznámý zástupný symbol při uložení i náhledu
	await page.goto('/nastaveni/emaily');
	await page.getByTestId('mail-template-invoice_issued').click();
	const form = page.getByTestId('mail-template-form');
	await page.getByLabel('Předmět').fill('Faktura {{neznamy.symbol}}');
	await form.getByRole('button', { name: 'Uložit' }).click();
	await expect(form.locator('.field-error')).toContainText('neznamy.symbol');
	await expect(page.getByLabel('Předmět')).toHaveValue('Faktura {{neznamy.symbol}}');
	await page.getByLabel('Předmět').fill('Faktura {{jiny.symbol}}');
	await page.getByTestId('mail-template-preview').click();
	await expect(form.locator('.field-error')).toContainText('jiny.symbol');

	// po opravě jde formulář (včetně editoru HTML po překreslení) normálně uložit
	await page.getByLabel('Předmět').fill('Faktura {{invoice.number}}');
	await page.getByTestId('placeholder-customer.name').click();
	await expect(page.getByLabel('Text e-mailu (HTML)')).toHaveValue(/\{\{customer\.name\}\}/);
	await form.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Šablona je uložená.')).toBeVisible();
});
