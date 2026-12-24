import { expect, test } from '@playwright/test';
import path from 'node:path';
import { createDraft, issueFromEditor, pdfText, registerWithBank } from '../support/app';

// fiktivní export ISDOC (kopie tests/Fixtures/isdoc): ZIP se 3 fakturami dodavatele IČO 12345678 + PDF navíc
// a faktura cizího dodavatele
const exportZip = path.resolve('fixtures/export.zip'); // cwd = tests/e2e
const foreign = path.resolve('fixtures/cizi-dodavatel.isdoc');

// Migrace dat: odkaz z prázdného seznamu faktur (stránka není v menu), kontrola (náhled bez zápisu), import
// se zachovanými soubory, převzatá faktura s původním souborem a PDF, opakovaný import = duplicity,
// navázání číselné řady na převzaté číslo.
test('migrace: náhled a import vydaných faktur z ISDOC, duplicity, navázání řady', async ({ page }) => {
	await registerWithBank(page, 'Jana Testovací', '12345678');

	await page.goto('/faktury');
	await expect(page.locator('aside nav')).not.toContainText('Migrace');
	await page.getByTestId('migrate-link').click();
	await expect(page.getByRole('heading', { name: 'Migrace dat' })).toBeVisible();
	await expect(page.getByText('Zatím jste nic nepřevzali.')).toBeVisible();

	// náhled: nic se neuloží
	await page.getByLabel('Soubory dokladů').setInputFiles([exportZip, foreign]);
	await page.getByRole('button', { name: 'Zkontrolovat' }).click();
	await expect(page.getByTestId('import-summary')).toHaveText('K převzetí 3, už existuje 0, s chybou 1, nových kontaktů 3.');
	const rows = page.getByTestId('import-row');
	await expect(rows).toHaveCount(4);
	await expect(page.locator('[data-testid="import-row"][data-number="2511000041"]')).toContainText('ACME s.r.o.');
	await expect(page.locator('[data-testid="import-row"][data-number="2511000041"]')).toContainText(/18\s450,50\s*Kč/);
	await expect(page.locator('[data-testid="import-row"][data-number="2511000041"]')).toContainText('navazuje na řadu Faktury vydané');
	await expect(page.locator('[data-testid="import-row"][data-number="2511000042"]')).toContainText('založí se nový kontakt');
	await expect(page.getByTestId('import-error')).toContainText('Dodavatelem dokladu je Cizí firma s.r.o. (IČO 99999999)');
	await expect(page.getByText('Vše v pořádku? Klikněte na Importovat')).toBeVisible();
	await expect(page.getByTestId('import-history-row')).toHaveCount(0);

	// import se stejnými (stále vybranými) soubory
	page.once('dialog', (dialog) => dialog.accept());
	await page.getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByText('Převzato faktur: 3 (už existovalo 0, s chybou 1).')).toBeVisible();
	await expect(page.getByTestId('import-summary')).toHaveText('Převzato 3, už existovalo 0, s chybou 1, nových kontaktů 3.');
	await expect(page.locator('[data-testid="import-row"][data-status="imported"]')).toHaveCount(3);
	await expect(page.getByTestId('import-history-row')).toHaveCount(1);
	await expect(page.getByTestId('import-history-row')).toContainText('převzato 3, existovalo 0, chyby 1');

	// převzatá faktura: vystavená s původním číslem, štítek, původní soubor, PDF
	await page.locator('[data-testid="import-row"][data-number="2511000041"] a').click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Faktura 2511000041');
	await expect(page.getByTestId('invoice-badges')).toContainText('nezaplaceno');
	await expect(page.getByTestId('invoice-imported')).toHaveText('převzato');
	await expect(page.getByTestId('integrity')).toContainText('Obsah odpovídá otisku');
	await expect(page.getByTestId('invoice-items').getByText('Vývoj e-shopu')).toBeVisible(); // text je i v dialogu odeslání
	const sourceDownload = page.waitForEvent('download');
	await page.getByTestId('more-actions').click();
	await page.getByTestId('source-download').click();
	expect((await sourceDownload).suggestedFilename()).toBe('2511000041.isdoc');
	const pdf = await page.request.get(page.url() + '/pdf');
	expect(pdf.ok()).toBeTruthy();
	const text = await pdfText(await pdf.body());
	expect(text).toContain('2511000041');
	expect(text).toContain('ACME s.r.o.');

	// převzaté faktury v seznamu
	await page.goto('/faktury');
	await expect(page.getByRole('row').filter({ hasText: 'FV-2024-0107' })).toContainText('Jan Novák');

	// opakovaný import: vše už existuje
	await page.goto('/nastaveni/firma');
	await page.getByTestId('migrate-link').click();
	await page.getByLabel('Soubory dokladů').setInputFiles(exportZip);
	await page.getByRole('button', { name: 'Zkontrolovat' }).click();
	await expect(page.getByTestId('import-summary')).toHaveText('K převzetí 0, už existuje 3, s chybou 0, nových kontaktů 0.');
	await expect(page.locator('[data-testid="import-row"][data-status="duplicate"]')).toHaveCount(3);

	// řada navazuje na převzaté číslo 2511000042
	await createDraft(page, 'Klient s.r.o.', [{ name: 'Prosinec', quantity: '1', unitPrice: '1000' }], '2025-12-31', '2026-01-14');
	await issueFromEditor(page, '2511000043');
});

// Převzatá faktura s číslem mimo číselné řady (bez řady): odemknutí, úprava a uložení s novým PDF;
// chyba formuláře v editoru se po AJAX odeslání zobrazí (dřív se nepřekreslilo nic).
test('migrace: úprava odemčené převzaté faktury bez číselné řady', async ({ page }) => {
	await registerWithBank(page, 'Jana Upravující', '12345678');
	await page.goto('/nastaveni/firma');
	await page.getByTestId('migrate-link').click();
	await page.getByLabel('Soubory dokladů').setInputFiles(exportZip);
	page.once('dialog', (dialog) => dialog.accept());
	await page.getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByText('Převzato faktur: 3 (už existovalo 0, s chybou 0).')).toBeVisible();

	await page.goto('/faktury');
	await page.getByRole('row').filter({ hasText: 'FV-2024-0107' }).getByRole('link').first().click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Faktura FV-2024-0107');
	await page.getByTestId('unlock-button').click();
	await page.getByTestId('unlock-dialog').getByRole('button', { name: 'Odemknout' }).click();
	await expect(page.getByTestId('issued-edit-hint')).toBeVisible();

	// chyba zjištěná až serverem (období obráceně) se po AJAX odeslání zobrazí u pole
	await page.locator('[name="periodFrom"]').fill('2024-02-01');
	await page.locator('[name="periodTo"]').fill('2024-01-01');
	await page.getByTestId('save-issued').click();
	await expect(page.getByText('Konec období musí být stejný nebo pozdější než začátek.')).toBeVisible();

	await page.locator('[name="periodFrom"]').fill('');
	await page.locator('[name="periodTo"]').fill('');
	await page.locator('[name="items[0][name]"]').fill('Upravená položka');
	await page.getByTestId('save-issued').click();
	await expect(page.getByTestId('invoice-items')).toContainText('Upravená položka');
	const pdf = await page.request.get(new URL(page.url()).pathname + '/pdf');
	expect(pdf.ok()).toBeTruthy();
	expect(await pdfText(await pdf.body())).toContain('Upravená položka');
});
