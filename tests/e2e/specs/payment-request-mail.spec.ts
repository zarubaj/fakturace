import { expect, test } from '@playwright/test';
import { mailpitMessage, mailpitWait, registerWithBank, uniqueEmail } from '../support/app';

test('výzva k úhradě e-mailem (Mailpit) a automatické odeslání faktury po úhradě', async ({ page }) => {
	await registerWithBank(page, 'Výzvová Firma');
	const customerEmail = uniqueEmail('predplatitel');

	// SMTP (Mailpit) a automatické vystavení i odeslání faktury po úhradě výzvy
	await page.goto('/nastaveni/emaily');
	await page.getByLabel('Odesílání zapnuto').check();
	await page.getByLabel('Server (host)').fill('mailpit');
	await page.getByLabel('Port').fill('1025');
	await page.getByLabel('Zabezpečení').selectOption('none');
	await page.getByLabel('E-mail odesílatele').fill('fakturace@vyzvova.example');
	await page.getByTestId('mail-settings').getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Nastavení odesílání je uložené.')).toBeVisible();
	await page.goto('/nastaveni/rady');
	const settings = page.getByTestId('proforma-settings');
	await expect(settings.getByLabel('Po úplné úhradě výzvy automaticky vystavit fakturu')).toBeChecked();
	await settings.getByLabel('Automaticky vystavenou fakturu hned odeslat e-mailem').check();
	await settings.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Uloženo.')).toBeVisible();

	// výzva s e-mailem odběratele
	await page.goto('/vyzvy/nova');
	const inline = page.getByTestId('inline-customer');
	await inline.getByLabel('Název / jméno').fill('Předplatitel s.r.o.');
	await inline.getByLabel('E-mail').fill(customerEmail);
	await page.locator('[name="items[0][name]"]').fill('Předplatné červen');
	await page.locator('[name="items[0][unitPrice]"]').fill('1 200');
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	await page.locator('#issue-dialog').getByRole('button', { name: 'Vystavit výzvu' }).click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Výzva k úhradě 2631000001');

	// odeslání výzvy: šablona výzvy, upozornění na fakturu po úhradě, příloha vyzva-k-uhrade
	await page.getByTestId('send-button').click();
	const dialog = page.getByTestId('send-dialog');
	await expect(dialog.getByRole('heading', { name: 'Odeslat výzvu e-mailem' })).toBeVisible();
	await expect(dialog.getByLabel('Přiložit PDF výzvy')).toBeChecked();
	await expect(dialog.getByTestId('send-template')).toHaveValue('proforma_issued');
	await expect(dialog.getByLabel('Předmět')).toHaveValue('Výzva k úhradě 2631000001 – Výzvová Firma');
	await dialog.getByTestId('send-submit').click();
	await expect(page.getByText(`E-mail odeslán na ${customerEmail}.`)).toBeVisible();
	await expect(page.getByTestId('invoice-locked')).toBeVisible();
	const proformaMail = await mailpitWait(`to:"${customerEmail}" subject:"Výzva k úhradě 2631000001"`);
	expect(proformaMail.Attachments).toBe(1);
	expect((await mailpitMessage(proformaMail.ID)).attachments[0].FileName).toBe('vyzva-k-uhrade-2631000001.pdf');

	// úhrada → faktura vystavená a hned odeslaná
	await page.getByTestId('add-payment').click();
	await page.locator('#payment-dialog').getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByText('Výzva je uhrazená – vystavena faktura 2611000001.')).toBeVisible();
	const invoiceMail = await mailpitWait(`to:"${customerEmail}" subject:"Faktura 2611000001 k výzvě 2631000001"`);
	expect((await mailpitMessage(invoiceMail.ID)).attachments[0].FileName).toBe('faktura-2611000001.pdf');
	await page.getByTestId('proforma-invoice-link').click();
	await expect(page.getByTestId('invoice-sent')).toBeVisible();
	await expect(page.getByTestId('deliveries')).toContainText('Faktura po úhradě výzvy');
});
