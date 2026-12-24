import { expect, test } from '@playwright/test';
import { registerWithBank } from '../support/app';

test('pravidelný doklad: šablona měsíční výzvy, náhled období se symboly, vystavit nyní, pozastavení', async ({ page }) => {
	await registerWithBank(page, 'Pravidelná Firma');
	await page.goto('/kontakty/novy');
	await page.getByLabel('Název / jméno').fill('Předplatitel s.r.o.');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByTestId('contact-table')).toContainText('Předplatitel s.r.o.');

	// nová šablona z menu
	await page.getByTestId('menu-recurring').click();
	await expect(page.getByRole('heading', { name: 'Pravidelné doklady' })).toBeVisible();
	await page.getByTestId('new-recurring').click();
	const form = page.getByTestId('recurring-form');
	await form.getByLabel('Název šablony').fill('Předplatné podpory');
	await form.getByLabel('Odběratel').selectOption({ label: 'Předplatitel s.r.o.' });
	await expect(form.getByLabel('Pravidelně vystavit')).toHaveValue('proforma');
	await form.getByLabel('Začátek prvního období').fill('2026-04-01');
	await expect(page.getByTestId('period-placeholders')).toContainText('{mesic}');
	// neznámý symbol období → chyba u položky
	await page.locator('[name="items[0][name]"]').fill('Podpora {mesice}');
	await page.locator('[name="items[0][unitPrice]"]').fill('2 000');
	await page.getByTestId('recurring-save').click();
	await expect(page.getByText('Neznámý zástupný symbol {mesice}.')).toBeVisible();
	await page.locator('[name="items[0][name]"]').fill('Podpora {mesic} {rok}');
	await page.locator('[name="items[0][unitPrice]"]').fill('2 000');
	await page.getByTestId('recurring-save').click();
	await expect(page.getByText('Šablona je uložená.')).toBeVisible();
	await expect(page.getByTestId('recurring-name')).toHaveText('Předplatné podpory');

	// náhled příštích období s dosazeným textem
	const preview = page.getByTestId('recurring-preview');
	await expect(preview).toContainText('Podpora duben 2026');
	await expect(preview).toContainText('Podpora květen 2026');
	await expect(page.getByTestId('recurring-next')).toHaveText('1. 4. 2026');

	// vystavit nyní → výzva k úhradě za duben, šablona se posune
	page.once('dialog', (dialog) => dialog.accept());
	await page.getByTestId('recurring-issue-now').click();
	await expect(page.getByText('Vystaven doklad 2631000001.')).toBeVisible();
	await expect(page.getByTestId('recurring-next')).toHaveText('1. 5. 2026');
	await page.getByTestId('invoice-table').getByRole('link', { name: '2631000001' }).click();
	await expect(page).toHaveURL(/\/vyzvy\/\d+(\?|$)/);
	await expect(page.getByTestId('invoice-number')).toHaveText('Výzva k úhradě 2631000001');
	await expect(page.getByTestId('invoice-period')).toHaveText('1. 4. 2026 – 30. 4. 2026');

	// pozastavení a obnovení
	await page.goto('/pravidelne');
	await page.getByTestId('recurring-table').getByRole('link', { name: 'Předplatné podpory' }).click();
	await page.getByTestId('recurring-pause').click();
	await expect(page.getByTestId('recurring-paused')).toBeVisible();
	await page.getByTestId('recurring-resume').click();
	await expect(page.getByText('Šablona je obnovená.')).toBeVisible();
});
