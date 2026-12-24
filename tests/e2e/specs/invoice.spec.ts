import { expect, test } from '@playwright/test';
import { createDraft, issueFromEditor, pdfText, registerWithBank } from '../support/app';

test.describe.configure({ mode: 'serial' });

test('koncept se 3 položkami, živý součet, vystavení, PDF, číslování a platby', async ({ page }) => {
	await registerWithBank(page, 'Eva Fakturující');

	// koncept: živý součet v editoru
	await createDraft(page, 'Zákazník A s.r.o.', [
		{ name: 'Vývoj', quantity: '10,5', unitPrice: '1 200' },
		{ name: 'Hosting', quantity: '1', unitPrice: '199,90' },
		{ name: 'Doména', quantity: '2', unitPrice: '250' },
	]);
	await expect(page.getByTestId('live-total')).toHaveText(/13\s299,90\s*Kč/);

	// uložit koncept → seznam ho ukazuje jako koncept bez čísla
	await page.getByRole('button', { name: 'Uložit koncept' }).click();
	await expect(page.getByText('Koncept je uložený.')).toBeVisible();
	await page.goto('/faktury');
	await expect(page.getByTestId('invoice-table')).toContainText('koncept');

	// vystavení s náhledem čísla
	await page.getByTestId('invoice-table').getByRole('link', { name: 'koncept' }).click();
	await page.getByRole('link', { name: 'Upravit' }).click();
	await issueFromEditor(page, '2611000001');
	await expect(page.getByTestId('invoice-total')).toHaveText(/13\s299,90\s*Kč/);
	await expect(page.getByTestId('integrity')).toContainText('odpovídá');
	// vystavená neodeslaná faktura jde ještě upravit (zamkne ji až odeslání – specs/mail.spec.ts)
	await expect(page.getByTestId('edit-issued')).toBeVisible();
	await expect(page.getByTestId('invoice-not-sent')).toBeVisible();

	// PDF ke stažení: číslo, odběratel, částka, Neplátce DPH, QR
	const download = page.waitForEvent('download');
	await page.getByTestId('pdf-download').click();
	const file = await (await download).createReadStream();
	const chunks: Buffer[] = [];
	for await (const chunk of file) {
		chunks.push(chunk as Buffer);
	}
	const pdf = Buffer.concat(chunks);
	const text = await pdfText(pdf);
	expect(text).toContain('Faktura 2611000001');
	expect(text).toContain('Zákazník A s.r.o.');
	expect(text).toContain('Neplátce DPH');
	expect(text).toMatch(/Celkem k úhradě 13 299,90 Kč/);
	expect(text).toContain('2611000001');
	expect(text).toContain('QR platba');
	expect(pdf.includes('/Subtype /Image')).toBe(true);

	// druhá faktura navazuje
	await createDraft(page, 'Zákazník B', [{ name: 'Konzultace', quantity: '1', unitPrice: '1000' }]);
	await issueFromEditor(page, '2611000002');

	// faktura s datem 31. 12. předchozího roku dostane číslo řady 2025
	await createDraft(page, 'Zákazník C', [{ name: 'Prosincová práce', quantity: '1', unitPrice: '500' }], '2025-12-31', '2026-01-14');
	await issueFromEditor(page, '2511000001');

	// částečná platba → „částečně“, doplatek → „zaplaceno“, smazání platby → zpět
	await page.goto('/faktury');
	await page.getByRole('link', { name: '2611000002' }).click();
	await page.getByTestId('add-payment').click();
	await page.locator('#payment-dialog').getByLabel('Částka').fill('400');
	await page.locator('#payment-dialog').getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('částečně');
	await expect(page.getByTestId('invoice-remaining')).toHaveText(/600,00\s*Kč/);
	await page.getByTestId('mark-paid').click();
	await expect(page.getByTestId('invoice-badges')).toContainText('zaplaceno');
	page.once('dialog', (d) => d.accept());
	await page.getByTestId('payments').getByRole('link', { name: 'Smazat' }).last().click();
	await expect(page.getByTestId('invoice-badges')).toContainText('částečně');

	// storno: s platbou odmítnuto, po smazání plateb projde, číslo zůstává
	page.once('dialog', (d) => d.accept());
	await page.getByTestId('payments').getByRole('link', { name: 'Smazat' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('nezaplaceno');
	await page.getByTestId('more-actions').click();
	await page.getByTestId('cancel-button').click();
	await page.locator('#cancel-dialog').getByLabel('Důvod storna').fill('Chybný odběratel');
	await page.locator('#cancel-dialog').getByRole('button', { name: 'Stornovat' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('stornováno');
	await expect(page.getByTestId('invoice-number')).toHaveText('Faktura 2611000002');
	await expect(page.getByTestId('add-payment')).toHaveCount(0);

	// smazání poslední vystavené neodeslané faktury: číslo se uvolní a další faktura ho dostane znovu
	await createDraft(page, 'Zákazník D', [{ name: 'Omyl', quantity: '1', unitPrice: '100' }]);
	await issueFromEditor(page, '2611000003');
	await page.getByTestId('more-actions').click();
	await page.getByTestId('delete-issued-button').click();
	await expect(page.getByTestId('delete-issued-dialog')).toContainText('2611000003');
	await page.getByTestId('delete-issued-confirm').click();
	await expect(page.getByText('Faktura 2611000003 je smazaná')).toBeVisible();
	await expect(page.getByTestId('invoice-table')).not.toContainText('2611000003');
	await createDraft(page, 'Zákazník E', [{ name: 'Správně', quantity: '1', unitPrice: '100' }]);
	await issueFromEditor(page, '2611000003');
});

test('validační chyby formuláře faktury', async ({ page }) => {
	await registerWithBank(page, 'Eva Validační');
	await page.goto('/faktury/nova');
	await page.locator('[name="items[0][name]"]').fill('Položka');
	await page.locator('[name="items[0][unitPrice]"]').fill('abc');
	await page.getByRole('button', { name: 'Uložit koncept' }).click();
	await expect(page.getByText('Zadejte číslo (desetinná čárka nebo tečka).')).toBeVisible();
	// koncept bez odběratele jde uložit, ale ne vystavit
	await page.locator('[name="items[0][unitPrice]"]').fill('100');
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	await page.locator('#issue-dialog').getByRole('button', { name: 'Vystavit fakturu' }).click();
	await expect(page.locator('#issue-dialog')).toContainText('Vyplňte odběratele.');
});

// Dialogy jdou zavřít křížkem v hlavičce – i dialog vystavení otevřený s chybou (nulová faktura nejde vystavit).
test('dialog vystavení s chybou jde zavřít křížkem', async ({ page }) => {
	await registerWithBank(page, 'Eva Nulová');
	await createDraft(page, 'Klient zdarma', [{ name: 'Konzultace zdarma', quantity: '1', unitPrice: '0' }]);
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	const dialog = page.locator('#issue-dialog');
	await expect(dialog).toBeVisible();
	await dialog.getByRole('button', { name: 'Vystavit fakturu' }).click();
	await expect(dialog).toBeVisible();
	await expect(dialog).toContainText('Celková částka musí být kladná.');
	await dialog.getByTestId('dialog-close').click();
	await expect(dialog).toBeHidden();
	await expect(page.getByRole('heading', { level: 1 })).toHaveText('Faktura koncept');
});

// Nový kontakt přímo z editoru: založí se, dialog se zavře, vybere se jako odběratel a rozepsaná faktura zůstane.
test('nový kontakt z editoru faktury', async ({ page }) => {
	await registerWithBank(page, 'Eva Kontaktní');
	await page.goto('/faktury/nova');
	await page.locator('[name="items[0][name]"]').fill('Rozepsaná položka');
	await page.locator('[name="items[0][quantity]"]').fill('1');
	await page.locator('[name="items[0][unitPrice]"]').fill('500');

	await page.getByRole('button', { name: 'Nový kontakt' }).click();
	const dialog = page.locator('#contact-dialog');
	await dialog.locator('[name="name"]').fill('Nový odběratel s.r.o.');
	await dialog.locator('[name="city"]').fill('Brno');
	await dialog.locator('button[type="submit"], button[name="send"]').click();

	await expect(dialog).toBeHidden();
	await expect(page.getByTestId('contact-select').locator('option:checked')).toHaveText('Nový odběratel s.r.o.');
	await expect(page.getByTestId('inline-customer')).toBeHidden();
	await expect(page.locator('[name="items[0][name]"]')).toHaveValue('Rozepsaná položka');

	await page.getByRole('button', { name: 'Uložit koncept' }).click();
	await expect(page.getByText('Koncept je uložený.')).toBeVisible();
	await expect(page.locator('main')).toContainText('Nový odběratel s.r.o.');
});
