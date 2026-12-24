import { expect, test } from '@playwright/test';
import { pdfText, registerWithBank } from '../support/app';

test('výzva k úhradě: vlastní seznam a řada VU, období plnění, PDF „Toto není daňový doklad“, mezi fakturami není', async ({ page }) => {
	await registerWithBank(page, 'Petra Předplatná');

	// menu → seznam výzev s upozorněním, že nejde o účetní doklad
	await page.getByTestId('menu-payment-requests').click();
	await expect(page).toHaveURL(/\/vyzvy(\?|$)/);
	await expect(page.getByRole('heading', { name: 'Výzvy k úhradě' })).toBeVisible();
	await expect(page.getByTestId('proforma-hint')).toContainText('není účetní ani daňový doklad');

	// nová výzva s obdobím předplatného
	await page.getByTestId('new-document').click();
	await expect(page).toHaveURL(/\/vyzvy\/nova$/);
	await expect(page.getByRole('heading', { name: 'Nová výzva' })).toBeVisible();
	await expect(page.getByText('Prázdné = číslice z čísla výzvy.')).toBeVisible();
	await page.getByTestId('inline-customer').getByLabel('Název / jméno').fill('Předplatitel s.r.o.');
	await page.locator('[name="items[0][name]"]').fill('Předplatné duben');
	await page.locator('[name="items[0][quantity]"]').fill('1');
	await page.locator('[name="items[0][unitPrice]"]').fill('3 000');
	await page.getByLabel('Období od').fill('2026-04-01');
	await page.getByLabel('Období do').fill('2026-04-30');

	// vystavení: číslo z řady výzev VU
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	const dialog = page.locator('#issue-dialog');
	await expect(dialog).toBeVisible();
	await expect(dialog.getByRole('heading', { name: 'Vystavit výzvu k úhradě' })).toBeVisible();
	await expect(dialog.getByTestId('next-number')).toContainText('2631000001');
	await dialog.getByRole('button', { name: 'Vystavit výzvu' }).click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Výzva k úhradě 2631000001');
	await expect(page).toHaveURL(/\/vyzvy\/\d+(\?|$)/);
	await expect(page.getByText('Výzva k úhradě 2631000001 je vystavená.')).toBeVisible();
	await expect(page.getByTestId('proforma-hint')).toBeVisible();
	await expect(page.getByTestId('invoice-period')).toHaveText('1. 4. 2026 – 30. 4. 2026');
	// výzvu jde uhradit i ručně vystavit fakturu
	await expect(page.getByTestId('add-payment')).toBeVisible();
	await expect(page.getByTestId('invoice-from-proforma')).toBeVisible();

	// PDF
	const download = page.waitForEvent('download');
	await page.getByTestId('pdf-download').click();
	const stream = await (await download).createReadStream();
	const chunks: Buffer[] = [];
	for await (const chunk of stream) {
		chunks.push(chunk as Buffer);
	}
	expect((await download).suggestedFilename()).toBe('vyzva-k-uhrade-2631000001.pdf');
	const text = await pdfText(Buffer.concat(chunks));
	expect(text).toContain('Výzva k úhradě 2631000001');
	expect(text).toContain('Toto není daňový doklad.');
	expect(text).toContain('Po připsání platby vystavíme fakturu.');
	expect(text).not.toContain('DUZP');

	// seznam výzev ji ukazuje, mezi fakturami není
	await page.getByTestId('menu-payment-requests').click();
	await expect(page.getByTestId('invoice-table')).toContainText('2631000001');
	await page.getByRole('link', { name: 'Faktury', exact: true }).click();
	await expect(page).toHaveURL(/\/faktury(\?|$)/);
	await expect(page.getByText('Zatím nemáte žádné faktury.')).toBeVisible();

	// odkaz z tabulky výzev vede na adresu výzvy
	await page.getByTestId('menu-payment-requests').click();
	await page.getByTestId('invoice-table').getByRole('link', { name: '2631000001' }).click();
	await expect(page).toHaveURL(/\/vyzvy\/\d+(\?|$)/);

	// zrušení bez důvodu (výzva není účetní doklad – žádný opravný doklad)
	await page.getByTestId('more-actions').click();
	await page.getByTestId('cancel-button').click();
	const cancelDialog = page.locator('#cancel-dialog');
	await expect(cancelDialog.getByRole('heading', { name: 'Zrušit výzvu k úhradě' })).toBeVisible();
	await cancelDialog.getByRole('button', { name: 'Zrušit výzvu' }).click();
	await expect(page.getByText('Výzva je zrušená.')).toBeVisible();
	await expect(page.getByTestId('invoice-badges')).toContainText('zrušeno');
	await expect(page.getByText(/^\s*Zrušeno \d/)).toBeVisible();

	// druhá výzva: smazání poslední neodeslané, číslo se uvolní
	await page.goto('/vyzvy/nova');
	await page.getByTestId('inline-customer').getByLabel('Název / jméno').fill('Jednorázový odběratel');
	await page.locator('[name="items[0][name]"]').fill('Konzultace');
	await page.locator('[name="items[0][unitPrice]"]').fill('1 000');
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	await page.locator('#issue-dialog').getByRole('button', { name: 'Vystavit výzvu' }).click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Výzva k úhradě 2631000002');
	await page.getByTestId('more-actions').click();
	await page.getByTestId('delete-issued-button').click();
	await expect(page.getByTestId('delete-issued-dialog')).toContainText('Výzva 2631000002 se smaže');
	await page.getByTestId('delete-issued-confirm').click();
	await expect(page.getByText('Výzva 2631000002 je smazaná, číslo dostane další výzva.')).toBeVisible();
	await expect(page).toHaveURL(/\/vyzvy(\?|$)/);
	await expect(page.getByTestId('invoice-table')).not.toContainText('2631000002');

	// úhrada výzvy → faktura automaticky (číslo z řady faktur, VS z výzvy)
	await page.goto('/vyzvy/nova');
	await page.getByTestId('inline-customer').getByLabel('Název / jméno').fill('Platící odběratel');
	await page.locator('[name="items[0][name]"]').fill('Předplatné květen');
	await page.locator('[name="items[0][unitPrice]"]').fill('2 500');
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	await page.locator('#issue-dialog').getByRole('button', { name: 'Vystavit výzvu' }).click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Výzva k úhradě 2631000002');
	await page.getByTestId('add-payment').click();
	await page.locator('#payment-dialog').getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByText('Výzva je uhrazená – vystavena faktura 2611000001.')).toBeVisible();
	await expect(page.getByTestId('proforma-settled')).toContainText('Vyřízeno fakturou 2611000001');
	await expect(page.getByTestId('payments-moved')).toBeVisible();
	await expect(page.getByTestId('add-payment')).toHaveCount(0);

	// faktura: odkaz na výzvu, zaplacená, mezi fakturami
	await page.getByTestId('proforma-invoice-link').click();
	await expect(page).toHaveURL(/\/faktury\/\d+(\?|$)/);
	await expect(page.getByTestId('invoice-number')).toHaveText('Faktura 2611000001');
	await expect(page.getByTestId('invoice-from-proforma-info')).toContainText('2631000002');
	await expect(page.getByTestId('invoice-badges')).toContainText('zaplaceno');

	// storno faktury vrátí platbu na výzvu → výzva čeká na fakturu → vystavit ručně
	await page.getByTestId('more-actions').click();
	await page.getByTestId('cancel-button').click();
	await page.locator('#cancel-dialog').getByLabel('Důvod storna').fill('chybná položka');
	await page.locator('#cancel-dialog').getByRole('button', { name: 'Stornovat' }).click();
	await page.getByTestId('invoice-from-proforma-info').getByRole('link').click();
	await expect(page.getByTestId('proforma-awaits-invoice')).toBeVisible();
	await page.getByTestId('invoice-from-proforma').click();
	await page.locator('#invoice-dialog').getByRole('button', { name: 'Vystavit fakturu' }).click();
	await expect(page.getByTestId('invoice-number')).toHaveText('Faktura 2611000002');
	await expect(page.getByText('Faktura 2611000002 je vystavená, platby výzvy přešly na ni.')).toBeVisible();
	await expect(page.getByTestId('invoice-remaining')).toHaveText(/0,00/);
});
