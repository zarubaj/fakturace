import { expect, test } from '@playwright/test';
import { createDraft, issueFromEditor, registerWithBank } from '../support/app';

// čas E2E serveru je pevně 1. 3. 2026
test('registrace k DPH: plátce od zítřka, překryv odmítnut, ukončení, identifikovaná osoba ověřená v registru, smazání', async ({ page }) => {
	await registerWithBank(page, 'Dana Plátcová');
	await page.goto('/nastaveni/firma');
	const vat = page.getByTestId('vat-registrations');
	await expect(vat.getByTestId('vat-current')).toHaveText('Neplátce DPH');
	await expect(vat).toContainText('Žádná registrace – jste neplátce DPH.');

	// plátce od 2. 3. 2026 (rozhodnutí FÚ zapsané předem)
	await vat.getByRole('link', { name: 'Přidat registraci' }).click();
	await page.getByLabel('Stav', { exact: true }).selectOption('payer');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ8001011234');
	await page.getByLabel('Platí od').fill('2026-03-02');
	await page.getByLabel('Zdaňovací období').selectOption('quarter');
	await page.getByLabel('Poznámka').fill('č. j. 123/26');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Uloženo.')).toBeVisible();
	await expect(vat.getByTestId('vat-current')).toHaveText('Neplátce DPH');
	await expect(vat.getByTestId('vat-next')).toHaveText('Od 2. 3. 2026: Plátce DPH');
	const row = vat.locator('tbody tr').first();
	await expect(row).toContainText('Plátce DPH');
	await expect(row).toContainText('2. 3. 2026');
	await expect(row).toContainText('trvá');
	await expect(row).toContainText('čtvrtletí');
	await expect(row).toContainText('č. j. 123/26');

	// identifikovaná osoba od dneška by se překrývala → chyba u pole
	await vat.getByRole('link', { name: 'Přidat registraci' }).click();
	await page.getByLabel('Stav', { exact: true }).selectOption('identified');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ8001011234');
	await page.getByLabel('Platí od').fill('2026-03-05');
	await page.getByLabel('Platí do').fill('2026-03-31');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText(/Registrace se překrývá s jinou registrací \(2\. 3\. 2026 – …\)/)).toBeVisible();

	// ukončení k 31. 12. 2026
	await page.goto('/nastaveni/firma');
	await vat.getByTestId('vat-end').first().click();
	await page.getByLabel('Poslední den registrace').fill('2026-12-31');
	await page.getByRole('button', { name: 'Uložit konec' }).click();
	await expect(page.getByText('Konec registrace je uložený.')).toBeVisible();
	await expect(vat.locator('tbody tr').first()).toContainText('31. 12. 2026');

	// identifikovaná osoba dnes (1. 3.) – DIČ se ověří v Registru plátců DPH
	await vat.getByRole('link', { name: 'Přidat registraci' }).click();
	await page.getByLabel('Stav', { exact: true }).selectOption('identified');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ 8001011234');
	await page.getByLabel('Platí od').fill('2026-03-01');
	await page.getByLabel('Platí do').fill('2026-03-01');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('DIČ CZ8001011234 je v Registru plátců DPH ověřené.')).toBeVisible();
	await expect(vat.getByTestId('vat-current')).toHaveText('Identifikovaná osoba od 1. 3. 2026');
	await expect(vat.getByTestId('vat-next')).toHaveText('Od 2. 3. 2026: Plátce DPH');

	// chybně zadanou registraci bez dokladů jde smazat
	page.once('dialog', (dialog) => dialog.accept());
	await vat.locator('tbody tr').first().getByRole('link', { name: 'Smazat' }).click();
	await expect(page.getByText('Smazáno.')).toBeVisible();
	await expect(vat.locator('tbody tr')).toHaveCount(1);
	await expect(vat.getByTestId('vat-current')).toHaveText('Neplátce DPH');
});

test('faktura plátce: blok DPH podle DUZP, sazby položek, rekapitulace v detailu', async ({ page }) => {
	await registerWithBank(page, 'Pavel Plátce');
	await page.goto('/nastaveni/firma/dph/nova');
	await page.getByLabel('Stav', { exact: true }).selectOption('payer');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ8001011234');
	await page.getByLabel('Platí od').fill('2026-02-01');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Uloženo.')).toBeVisible();

	await createDraft(page, 'Odběratel s.r.o.', [
		{ name: 'Vývoj', quantity: '10', unitPrice: '1000' },
		{ name: 'Kniha', quantity: '1', unitPrice: '500' },
	]);
	await expect(page.getByTestId('vat-status-at')).toHaveText('K datu plnění 1. 3. 2026: Plátce DPH');
	await expect(page.getByTestId('vat-block')).toBeVisible();
	await page.getByTestId('item-vat-rate').nth(1).selectOption('12');
	await expect(page.getByTestId('live-total')).toHaveText(/12\s660,00\sKč/);
	// výpočet serveru (preview_invoice_totals): základ a DPH
	await expect(page.getByTestId('live-vat')).toHaveText(/Základ 10\s500,00\sKč · DPH 2\s160,00\sKč/);
	// DUZP před registrací → bez DPH
	await page.getByLabel('DUZP').fill('2026-01-31');
	await expect(page.getByTestId('vat-status-at')).toHaveText('K datu plnění 31. 1. 2026: Neplátce DPH');
	await expect(page.getByTestId('vat-block')).toBeHidden();
	await expect(page.getByTestId('live-total')).toHaveText(/10\s500,00\sKč/);
	await expect(page.getByTestId('live-vat')).toBeHidden();
	await page.getByLabel('DUZP').fill('');
	await issueFromEditor(page, '2611000001');
	await expect(page.getByTestId('invoice-vat-mode')).toHaveText('S DPH (tuzemské plnění)');
	await expect(page.getByTestId('invoice-vat-line')).toHaveCount(2);
	await expect(page.getByTestId('invoice-vat-line').first()).toContainText('DPH 21 % ze základu');
	await expect(page.getByTestId('invoice-total')).toHaveText(/12\s660,00\sKč/);
	// seznam: filtr režimu DPH (jen u firmy s registrací)
	await page.goto('/faktury');
	await page.getByTestId('filter-vat').selectOption('with_vat');
	await expect(page.getByRole('link', { name: '2611000001' })).toBeVisible();
	await page.getByTestId('filter-vat').selectOption('eu_reverse_charge');
	await expect(page.getByText('Filtru neodpovídá žádná faktura.')).toBeVisible();
});

test('kontakt: české DIČ se ověří v Registru plátců DPH, nespolehlivý plátce je označený', async ({ page }) => {
	await registerWithBank(page, 'Karel Kontaktní');
	await page.goto('/kontakty/novy');
	await page.getByLabel('Název / jméno').fill('Nespolehlivý dodavatel s.r.o.');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ99999990');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await page.getByTestId('contact-table').getByRole('link', { name: 'Nespolehlivý dodavatel s.r.o.' }).click();
	await expect(page.getByTestId('contact-vat-unreliable')).toBeVisible();
	await expect(page.getByLabel('Plátce DPH')).toHaveValue('1');
	await page.getByTestId('contact-vat-check').click();
	await expect(page.getByText('Pozor: kontakt je v Registru plátců DPH veden jako nespolehlivý plátce.')).toBeVisible();
});

test('opravný daňový doklad z odeslané faktury plátce: storno nahrazené opravou, částečná oprava, vystavení', async ({ page }) => {
	await registerWithBank(page, 'Oto Opravný');
	await page.goto('/nastaveni/firma/dph/nova');
	await page.getByLabel('Stav', { exact: true }).selectOption('payer');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ8001011234');
	await page.getByLabel('Platí od').fill('2026-01-01');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await createDraft(page, 'Odběratel s.r.o.', [{ name: 'Vývoj', quantity: '10', unitPrice: '1000' }]);
	await issueFromEditor(page, '2611000001');
	// odeslání mimo aplikaci → zamčená faktura plátce: storno nahrazuje opravný doklad
	await page.getByTestId('more-actions').click();
	await page.getByTestId('mark-sent-button').click();
	await page.locator('#mark-sent-dialog').getByRole('button', { name: /Označit/ }).click();
	await expect(page.getByTestId('correction-hint')).toBeVisible();
	await page.getByTestId('more-actions').click();
	await expect(page.getByTestId('cancel-button')).toHaveCount(0);
	await page.getByTestId('correction-button').click();
	await page.locator('#correction-dialog').getByLabel('Důvod opravy').fill('Sleva z ceny – reklamace');
	await page.locator('#correction-dialog').getByRole('button', { name: 'Vystavit opravný doklad' }).click();
	await expect(page.getByText('Koncept opravného daňového dokladu je připravený')).toBeVisible();
	// částečná oprava: sleva 1 000 bez DPH
	await page.locator('[name="items[0][quantity]"]').fill('1');
	await expect(page.getByTestId('live-total')).toHaveText(/−1\s210,00\sKč|-1\s210,00\sKč/);
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	const dialog = page.locator('#issue-dialog');
	await expect(dialog.getByTestId('next-number')).toContainText('2641000001');
	await dialog.getByRole('button', { name: 'Vystavit opravný doklad' }).click();
	await expect(page.getByTestId('invoice-number')).toContainText('2641000001');
	await expect(page.getByTestId('correction-original')).toContainText('2611000001');
	await expect(page.getByTestId('correction-original')).toContainText('Sleva z ceny – reklamace');
	await page.getByTestId('correction-original').getByRole('link', { name: '2611000001' }).click();
	await expect(page.getByTestId('invoice-corrections')).toContainText('2641000001');
	await expect(page.getByTestId('menu-corrections')).toBeVisible();
	// zápočet opravy proti neuhrazené opravované faktuře (bez pohybu peněz)
	await page.getByTestId('invoice-corrections').getByRole('link', { name: '2641000001' }).click();
	await page.getByTestId('offset-button').click();
	await expect(page.getByTestId('offset-invoice')).toContainText(/2611000001 – zbývá 12\s100,00\sKč – opravovaná/);
	await page.locator('#offset-dialog').getByRole('button', { name: 'Započíst' }).click();
	await expect(page.getByText('Zápočet je zaznamenaný na opravném dokladu i na faktuře.')).toBeVisible();
	await expect(page.getByTestId('payments')).toContainText('Zápočet s fakturou 2611000001');
	await expect(page.getByTestId('offset-button')).toHaveCount(0);
	await page.getByTestId('correction-original').getByRole('link', { name: '2611000001' }).click();
	await expect(page.getByTestId('payments')).toContainText('Zápočet s opravným dokladem 2641000001');
});

test('neplátce fakturuje do EU odběrateli s DIČ: upozornění na registraci identifikované osoby', async ({ page }) => {
	await registerWithBank(page, 'Nela Neplátcová');
	await page.goto('/kontakty/novy');
	await page.getByLabel('Název / jméno').fill('Kunde GmbH');
	await page.getByLabel('DIČ', { exact: true }).fill('DE123456789');
	await page.getByLabel('Stát').fill('DE');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await page.goto('/faktury/nova');
	await page.getByTestId('contact-select').selectOption({ label: 'Kunde GmbH' });
	await page.locator('[name="items[0][name]"]').fill('Konzultace');
	await page.locator('[name="items[0][unitPrice]"]').fill('5000');
	await page.getByRole('button', { name: 'Uložit koncept' }).click();
	await expect(page.getByTestId('identification-duty')).toContainText('registrovat jako identifikovaná osoba');
	await page.getByTestId('identification-duty').getByRole('link', { name: 'Nastavení → Firma → DPH' }).click();
	await expect(page.getByTestId('vat-registrations')).toBeVisible();
});

test('Finance → DPH: přehled za období s výstupem, odpočtem a výsledkem', async ({ page }) => {
	await registerWithBank(page, 'Vilma Výkazová');
	await page.goto('/nastaveni/firma/dph/nova');
	await page.getByLabel('Stav', { exact: true }).selectOption('payer');
	await page.getByLabel('DIČ', { exact: true }).fill('CZ8001011234');
	await page.getByLabel('Platí od').fill('2026-01-01');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await createDraft(page, 'Odběratel s.r.o.', [{ name: 'Vývoj', quantity: '1', unitPrice: '10000' }]);
	await issueFromEditor(page, '2611000001');
	await page.getByTestId('menu-vat').click();
	await expect(page.getByTestId('vat-summary-period')).toHaveText('1. 3. 2026 – 31. 3. 2026');
	await expect(page.getByTestId('vat-summary-outputs')).toContainText('Tuzemská plnění 21 %');
	await expect(page.getByTestId('vat-summary-result')).toHaveText(/2\s100,00\sKč/);
	await page.getByTestId('vat-summary-switch').click();
	await expect(page.getByTestId('vat-summary-period')).toHaveText('1. 1. 2026 – 31. 3. 2026');
});
