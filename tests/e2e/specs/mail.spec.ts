import { expect, test } from '@playwright/test';
import { createDraft, issueFromEditor, login, mailpitMessage, mailpitWait, pdfText, registerWithBank, uniqueEmail } from '../support/app';

test.describe.configure({ mode: 'serial' });

test('SMTP firmy, šablona s náhledem, úprava vystavené faktury, odeslání do Mailpitu, zámek a odemknutí', async ({ page }) => {
	const email = await registerWithBank(page, 'Mailová Firma');
	const customerEmail = uniqueEmail('odberatel');

	// nastavení SMTP (Mailpit) a zkušební e-mail
	await page.goto('/nastaveni/emaily');
	await expect(page.getByTestId('settings-mail')).toHaveClass(/active/);
	// nová firma: odesílání vypnuté a prázdné nastavení jde uložit; zapnuté vyžaduje server
	const enabled = page.getByLabel('Odesílání zapnuto');
	await expect(enabled).not.toBeChecked();
	await page.getByTestId('mail-settings').getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Nastavení odesílání je uložené.')).toBeVisible();
	await enabled.check();
	await page.getByTestId('mail-settings').getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByTestId('mail-settings').getByText('Vyplňte prosím toto pole.').first()).toBeVisible();
	await page.getByLabel('Server (host)').fill('mailpit');
	await page.getByLabel('Port').fill('1025');
	await page.getByLabel('Zabezpečení').selectOption('none');
	await page.getByLabel('E-mail odesílatele').fill('fakturace@mailova.example');
	await page.getByTestId('mail-settings').getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Nastavení odesílání je uložené.')).toBeVisible();
	await page.getByTestId('mail-test').click();
	await expect(page.getByText(`Zkušební e-mail odeslán na ${email}.`)).toBeVisible();
	await expect(page.getByTestId('mail-last-test')).toContainText('v pořádku');
	await mailpitWait(`to:"${email}" subject:"zkušební"`);
	// stejný zkušební e-mail hned znovu neodejde (ochrana před duplicitami)
	await page.getByTestId('mail-test').click();
	await expect(page.getByText(/Stejný e-mail .* už odešel/)).toBeVisible();

	// šablona vystavení: úprava předmětu, náhled s ukázkovými daty (firma zatím nemá fakturu)
	await page.getByTestId('mail-template-invoice_issued').click();
	await page.getByLabel('Předmět').fill('Nová faktura {{invoice.number}} od {{supplier.name}}');
	await page.getByTestId('placeholder-customer.name').click(); // vloží {{customer.name}} na konec HTML
	await expect(page.getByLabel('Text e-mailu (HTML)')).toHaveValue(/\{\{customer\.name\}\}/);
	await page.getByTestId('mail-template-preview').click();
	await expect(page.getByTestId('mail-preview-subject')).toContainText('od Mailová Firma');
	await expect(page.getByTestId('mail-preview').frameLocator('iframe').locator('body')).toContainText('Ukázkový odběratel');
	await expect(page.getByTestId('mail-preview').frameLocator('iframe').locator('img[alt="QR platba"]')).toBeVisible();
	// náhled na e-mail přihlášeného uživatele (bez přílohy)
	await page.getByTestId('mail-template-send-preview').click();
	await expect(page.getByText(`Náhled odeslán na ${email}.`)).toBeVisible();
	const previewMail = await mailpitWait(`to:"${email}" subject:"[Náhled]"`);
	expect(previewMail.Attachments).toBe(0);
	await page.goto('/nastaveni/emaily');
	await page.getByTestId('mail-template-invoice_issued').click();
	await page.getByLabel('Předmět').fill('Nová faktura {{invoice.number}} od {{supplier.name}}');
	await page.getByTestId('mail-template-form').getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Šablona je uložená.')).toBeVisible();
	await expect(page.getByTestId('mail-templates')).toContainText('Nová faktura {{invoice.number}}');

	// kontakt s fakturačním e-mailem
	await page.goto('/kontakty/novy');
	await page.getByLabel('Název / jméno').fill('Mailový zákazník s.r.o.');
	await page.getByLabel('E-mail', { exact: true }).fill('info@zakaznik.example');
	await page.getByTestId('billing-emails').fill(customerEmail);
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByTestId('contact-table')).toContainText('Mailový zákazník s.r.o.');

	// faktura vystavená, neodeslaná → jde upravit (číslo zůstává, PDF se přegeneruje)
	await createDraft(page, 'dočasný', [{ name: 'Konzultace', quantity: '2', unitPrice: '1 000' }]);
	await page.getByTestId('contact-select').selectOption({ label: 'Mailový zákazník s.r.o.' });
	await issueFromEditor(page, '2611000001');
	await expect(page.getByTestId('invoice-not-sent')).toBeVisible();
	await expect(page.getByTestId('editable-hint')).toBeVisible();
	await page.getByTestId('edit-issued').click();
	await expect(page.getByTestId('issued-edit-hint')).toBeVisible();
	await page.locator('[name="items[0][unitPrice]"]').fill('1 500');
	await page.getByTestId('save-issued').click();
	await expect(page.getByText('Faktura je upravená a PDF přegenerované.')).toBeVisible();
	await expect(page.getByTestId('invoice-number')).toHaveText('Faktura 2611000001');
	await expect(page.getByTestId('invoice-total')).toHaveText(/3\s000,00\s*Kč/);
	await expect(page.getByTestId('integrity')).toContainText('odpovídá');
	const download = page.waitForEvent('download');
	await page.getByTestId('pdf-download').click();
	const chunks: Buffer[] = [];
	for await (const chunk of await (await download).createReadStream()) {
		chunks.push(chunk as Buffer);
	}
	expect(await pdfText(Buffer.concat(chunks))).toMatch(/Celkem k úhradě 3 000,00 Kč/);

	// odeslání e-mailem: příjemce z fakturačního e-mailu kontaktu, předmět ze šablony, PDF v příloze
	await page.getByTestId('send-button').click();
	const dialog = page.getByTestId('send-dialog');
	await expect(dialog.getByLabel('Komu')).toHaveValue(customerEmail);
	await expect(dialog.getByLabel('Předmět')).toHaveValue('Nová faktura 2611000001 od Mailová Firma');
	await dialog.getByTestId('send-submit').click();
	await expect(page.getByText(`E-mail odeslán na ${customerEmail}.`)).toBeVisible();
	await expect(page.getByTestId('invoice-sent')).toBeVisible();
	await expect(page.getByTestId('invoice-locked')).toBeVisible();
	await expect(page.getByTestId('edit-issued')).toHaveCount(0);
	await expect(page.getByTestId('unlock-button')).toBeVisible();
	await expect(page.getByTestId('deliveries')).toContainText(customerEmail);
	// odeslaný obsah v dialogu
	await page.getByTestId('delivery-show').first().click();
	await expect(page.getByTestId('delivery-dialog').first()).toBeVisible();
	await expect(page.getByTestId('delivery-dialog').first().getByTestId('delivery-subject')).toHaveText('Nová faktura 2611000001 od Mailová Firma');
	await expect(page.getByTestId('delivery-dialog').first().frameLocator('iframe').locator('body')).toContainText('Faktura 2611000001');
	await page.keyboard.press('Escape');
	const message = await mailpitWait(`to:"${customerEmail}" subject:"Nová faktura 2611000001"`);
	expect(message.Attachments).toBe(1);
	const detail = await mailpitMessage(message.ID);
	expect(detail.attachments[0].FileName).toBe('faktura-2611000001.pdf');
	expect(detail.attachments[0].ContentType).toBe('application/pdf');
	// QR platba jako vložený obrázek (Content-ID), ne URL ani data URI
	expect(detail.inline).toHaveLength(1);
	expect(detail.inline[0].ContentType).toBe('image/png');
	// stejný e-mail podruhé neodejde, nevznikne záznam odeslání
	await page.getByTestId('send-button').click();
	await page.getByTestId('send-dialog').getByTestId('send-submit').click();
	await expect(page.getByText(/Stejný e-mail .* už odešel/)).toBeVisible();
	await page.goto(page.url());
	await expect(page.getByTestId('delivery-show')).toHaveCount(1);

	// odemknout → upravit → označit ručně jako odeslané → znovu zamčeno
	await page.getByTestId('unlock-button').click();
	await expect(page.getByTestId('unlock-dialog')).toContainText('Doklad byl odeslán');
	await page.getByTestId('unlock-dialog').getByLabel('Důvod (nepovinné)').fill('překlep');
	await page.getByTestId('unlock-dialog').getByRole('button', { name: 'Odemknout' }).click();
	await expect(page.getByText('Faktura je odemčená')).toBeVisible();
	await expect(page.getByTestId('issued-edit-hint')).toBeVisible();
	await page.locator('[name="items[0][name]"]').fill('Konzultace (opraveno)');
	await page.getByTestId('save-issued').click();
	await expect(page.getByTestId('invoice-items')).toContainText('Konzultace (opraveno)');
	await expect(page.getByTestId('audit')).toContainText('Odemčeno pro úpravy');
	await expect(page.getByTestId('invoice-locked')).toHaveCount(0);
	// znovu zamknout ručním označením (doklad už jednou odeslaný – datum prvního odeslání zůstává)
	await page.getByTestId('more-actions').click();
	await page.getByTestId('mark-sent-button').click();
	await page.locator('#mark-sent-dialog').getByRole('button', { name: 'Označit jako odeslané' }).click();
	await expect(page.getByTestId('invoice-locked')).toBeVisible();
	await expect(page.getByTestId('deliveries').locator('tbody tr')).toHaveCount(2);

	// druhá faktura: ruční označení bez odeslání zamkne
	await createDraft(page, 'Poštovní zákazník', [{ name: 'Práce', quantity: '1', unitPrice: '500' }]);
	await issueFromEditor(page, '2611000002');
	await page.getByTestId('more-actions').click();
	await page.getByTestId('mark-sent-button').click();
	await page.locator('#mark-sent-dialog').getByLabel('Poznámka').fill('posláno poštou');
	await page.locator('#mark-sent-dialog').getByRole('button', { name: 'Označit jako odeslané' }).click();
	await expect(page.getByText('Faktura je označená jako odeslaná a zamčená.')).toBeVisible();
	await expect(page.getByTestId('invoice-locked')).toBeVisible();
	await expect(page.getByTestId('deliveries')).toContainText('posláno poštou');

	// seznam: filtr neodeslané ukáže jen první (odemčenou) fakturu; přehled počítá neodeslané
	await page.goto('/faktury');
	await page.getByTestId('filter-sent').selectOption('no');
	await expect(page.getByTestId('invoice-table').locator('tbody tr')).toHaveCount(0); // obě už byly odeslány (sent_at zůstává)
	await page.getByTestId('filter-sent').selectOption('yes');
	await expect(page.getByTestId('invoice-table').locator('tbody tr')).toHaveCount(2);
	await page.goto('/');
	await expect(page.getByTestId('stat-unsent')).toContainText('žádná faktura');
});

test('firma bez SMTP: tlačítko vede do nastavení; demo firma má Mailpit ze seedu', async ({ page }) => {
	await registerWithBank(page, 'Bez Pošty');
	await createDraft(page, 'Zákazník', [{ name: 'Práce', quantity: '1', unitPrice: '100' }]);
	await issueFromEditor(page, '2611000001');
	await expect(page.getByTestId('send-configure')).toHaveAttribute('href', /nastaveni\/emaily/);

	await page.context().clearCookies();
	await login(page);
	await page.goto('/nastaveni/emaily');
	await expect(page.getByLabel('Server (host)')).toHaveValue('mailpit');
});
