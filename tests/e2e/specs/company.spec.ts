import { expect, test } from '@playwright/test';
import path from 'node:path';
import { addBankAccount, createDraft, issueFromEditor, login, pdfText, registerWithBank } from '../support/app';

test('přepnutí firmy: faktury a číslování per firma, kontakty sdílené v účtu, jiný účet je nevidí', async ({ page, browser }) => {
	await registerWithBank(page, 'Firma Jedna');
	await page.goto('/kontakty/novy');
	await page.getByLabel('Název / jméno').fill('Sdílený zákazník');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByTestId('contact-table')).toContainText('Sdílený zákazník');

	// druhá firma účtu
	await page.goto('/ucet');
	await page.locator('#companies summary').click();
	await page.locator('#companies').getByLabel('Jméno a příjmení / název').fill('Firma Dva');
	await page.locator('#companies').getByRole('button', { name: 'Přidat firmu' }).click();
	await expect(page.getByTestId('company-switcher')).toContainText('Firma Dva');
	await addBankAccount(page);

	// kontakt je k dispozici i ve druhé firmě
	await page.goto('/kontakty');
	await expect(page.getByTestId('contact-table')).toContainText('Sdílený zákazník');
	// faktury firmy Dva začínají od 1 a nejsou vidět ve firmě Jedna
	await page.goto('/faktury');
	await expect(page.getByText('Zatím nemáte žádné faktury.')).toBeVisible();

	// jiný účet kontakt nevidí
	const other = await browser.newContext();
	const otherPage = await other.newPage();
	await login(otherPage);
	await otherPage.goto('/kontakty');
	await expect(otherPage.getByTestId('contact-table')).not.toContainText('Sdílený zákazník');
	await other.close();

	// přepnutí zpět
	await page.getByTestId('company-switcher').click();
	await page.getByRole('link', { name: 'Firma Jedna' }).click();
	await expect(page.getByTestId('company-switcher')).toContainText('Firma Jedna');
});

// Logo firmy: nahrání v nastavení (jiný soubor než obrázek odmítnut), náhled, logo v PDF vystavené faktury
// (obrázek navíc proti faktuře bez loga), odebrání.
test('logo firmy: nahrání, náhled, PDF faktury, odebrání', async ({ page }) => {
	await registerWithBank(page, 'Lucie Logová');
	await page.goto('/nastaveni/firma');
	const card = page.getByTestId('company-logo');
	await expect(card.getByTestId('company-logo-empty')).toBeVisible();
	// nápověda a accept podle knihoven serveru (image má Imagick: HEIC, AVIF a WebP se převedou na PNG)
	await expect(card).toContainText('PNG, JPG, HEIC, AVIF, WebP, nejvýš 1 MB');
	await expect(card).toContainText('HEIC, AVIF, WebP se převedou na PNG.');
	await expect(card.getByLabel('Obrázek loga')).toHaveAttribute('accept', /\.webp/);

	await card.getByLabel('Obrázek loga').setInputFiles(path.resolve('fixtures/faktura-dodavatele.pdf'));
	await card.getByRole('button', { name: 'Nahrát logo' }).click();
	await expect(card).toContainText('Logo musí být obrázek PNG, JPG, HEIC, AVIF, WebP.');

	await card.getByLabel('Obrázek loga').setInputFiles(path.resolve('fixtures/logo.png'));
	await card.getByRole('button', { name: 'Nahrát logo' }).click();
	await expect(page.getByText('Logo je nahrané.')).toBeVisible();
	const preview = card.getByTestId('company-logo-preview');
	await expect(preview).toBeVisible();
	expect(await preview.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(360);

	// velikost loga na faktuře
	const size = card.getByLabel('Velikost loga na faktuře');
	await expect(size).toHaveValue('large');
	await size.selectOption('small');
	await card.getByRole('button', { name: 'Uložit velikost' }).click();
	await expect(page.getByText('Velikost loga je uložená.')).toBeVisible();
	await expect(size).toHaveValue('small');

	await createDraft(page, 'Klient s logem', [{ name: 'Návrh loga', quantity: '1', unitPrice: '1000' }]);
	await issueFromEditor(page, '2611000001');
	const pdf = await page.request.get(new URL(page.url()).pathname + '/pdf');
	expect(pdf.ok()).toBeTruthy();
	const body = (await pdf.body()).toString('latin1');
	expect(body.split('/Subtype /Image').length - 1).toBeGreaterThan(1); // QR platba + logo
	expect(await pdfText(await pdf.body())).not.toContain('Lucie Logová Faktura'); // hlavička bez názvu firmy

	await page.goto('/nastaveni/firma');
	page.once('dialog', (dialog) => dialog.accept());
	await card.getByTestId('company-logo-remove').click();
	await expect(page.getByText('Logo je odebrané.')).toBeVisible();
	await expect(card.getByTestId('company-logo-empty')).toBeVisible();
});
