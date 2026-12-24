import { expect, test } from '@playwright/test';
import { createDraft, issueFromEditor, registerWithBank } from '../support/app';

test('kategorie: výchozí sada, skupina s podkategorií dědí daňový režim, smazání vlastní', async ({ page }) => {
	await registerWithBank(page, 'Kategorie Testová');
	await page.goto('/nastaveni/kategorie');
	const table = page.getByTestId('categories-table');
	await expect(table.getByTestId('category-row')).toHaveCount(18);
	await expect(table.getByRole('row', { name: /Sociální pojištění OSVČ/ })).toContainText('nedaňový');

	// skupina „Kancelář“ (výdaj, daňový)
	await page.getByTestId('category-new-group').click();
	await page.getByLabel('Název').fill('Kancelář');
	await page.getByLabel('Daňový režim').selectOption('taxable');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(table.getByRole('row', { name: /Kancelář/ })).toContainText('skupina');

	// podkategorie přes „+“ u skupiny: režim zadaný ve formuláři se nahradí režimem skupiny
	await table.getByRole('row', { name: /Kancelář/ }).getByRole('link', { name: 'Přidat kategorii do skupiny' }).click();
	await expect(page.getByLabel('Skupina')).toHaveValue(/\d+/);
	await page.getByLabel('Název').fill('Telefon a internet');
	await page.getByLabel('Daňový režim').selectOption('personal');
	await page.getByRole('button', { name: 'Uložit' }).click();
	const phone = table.getByRole('row', { name: /Telefon a internet/ });
	await expect(phone).toContainText('daňový');
	await expect(phone).not.toContainText('osobní');

	// výchozí kategorii nejde smazat (bez tlačítka), vlastní ano
	await expect(table.getByRole('row', { name: /Prodej služeb/ }).getByRole('link', { name: 'Smazat' })).toHaveCount(0);
	page.once('dialog', (d) => d.accept());
	await phone.getByRole('link', { name: 'Smazat' }).click();
	await expect(page.getByText('Smazáno.')).toBeVisible();
	await expect(table.getByRole('row', { name: /Telefon a internet/ })).toHaveCount(0);
});

test('kategorie na vydané faktuře: výchozí z firmy, kategorie položky, změna po vystavení', async ({ page }) => {
	await registerWithBank(page, 'Faktura Kategorie');
	// výchozí kategorie vydaných faktur
	await page.goto('/nastaveni/kategorie');
	await page.getByTestId('category-defaults').getByLabel('Vydané faktury').selectOption({ label: 'Ostatní příjmy' });
	await page.getByTestId('category-defaults').getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Uloženo.')).toBeVisible();

	await createDraft(page, 'Odběratel Kategorie', [
		{ name: 'Konzultace', quantity: '1', unitPrice: '1000' },
		{ name: 'Kniha', quantity: '1', unitPrice: '300' },
	]);
	await expect(page.getByLabel('Kategorie', { exact: true }).locator('option:checked')).toHaveText('Ostatní příjmy');
	// kategorie druhé položky za „Více“
	const second = page.locator('[data-item-row]').nth(1);
	await second.getByText('Více').click();
	await second.getByTestId('item-category').selectOption({ label: 'Prodej zboží' });
	await page.getByRole('button', { name: 'Uložit koncept' }).click();
	await expect(page.getByTestId('invoice-category')).toHaveText('Ostatní příjmy');
	await expect(page.getByTestId('item-category')).toHaveText('Prodej zboží');

	// v detailu (interní údaje) jde změnit kategorie hlavičky
	await page.getByLabel('Kategorie', { exact: true }).selectOption({ label: 'Prodej služeb' });
	await page.getByRole('button', { name: 'Uložit' }).last().click();
	await expect(page.getByTestId('invoice-category')).toHaveText('Prodej služeb');
	await expect(page.getByTestId('audit')).toContainText('Kategorie změněna');
});

test('faktura v EUR: kurz ČNB, účet v EUR, QR v EUR, platba s připsanou částkou v Kč', async ({ page }) => {
	await registerWithBank(page, 'Eurová Firma');
	await page.goto('/nastaveni/ucty/novy');
	await page.getByLabel('Název').fill('Wise EUR');
	await page.getByLabel('Číslo účtu').fill('2400123456');
	await page.getByLabel('Kód banky').fill('2010');
	await page.getByLabel('Měna').selectOption('EUR');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Wise EUR')).toBeVisible();

	await createDraft(page, 'Foreign GmbH', [{ name: 'Consulting', quantity: '10', unitPrice: '80' }]);
	await page.getByLabel('Měna').selectOption('EUR');
	const account = page.getByLabel('Bankovní účet');
	await account.selectOption((await account.locator('option', { hasText: 'Wise EUR' }).getAttribute('value')) ?? '');
	await expect(page.getByTestId('live-total')).toContainText('€');
	await issueFromEditor(page, '2611000001');
	await expect(page.getByTestId('invoice-total')).toHaveText(/800,00\s*EUR/);
	// fixtura kurzů: EUR = 25 Kč
	await expect(page.getByTestId('invoice-native')).toContainText('kurz 25');
	await expect(page.getByTestId('invoice-native')).toContainText(/20\s000,00\s*Kč/);

	// platba na korunový účet: celá částka v EUR, připsáno 19 760 Kč
	await page.getByTestId('add-payment').click();
	const dialog = page.locator('#payment-dialog');
	await expect(dialog.getByLabel('Částka')).toHaveValue('800,00');
	await dialog.getByLabel('Připsáno v Kč').fill('19760');
	await dialog.getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('zaplaceno');
	await expect(page.getByTestId('payment-native')).toHaveText(/19\s760,00\s*Kč/);
});

test('bankovní účty kontaktu a pokladna', async ({ page }) => {
	await registerWithBank(page, 'Účty Kontaktu');
	await page.goto('/kontakty/novy');
	await page.getByLabel('Název / jméno').fill('Dodavatel Účtů');
	await page.getByTestId('contact-bank-accounts').fill('000019-2000145399/0800\nDE89 3704 0044 0532 0130 00');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await page.getByRole('link', { name: 'Dodavatel Účtů' }).click();
	await expect(page.getByTestId('contact-bank-accounts')).toHaveValue('19-2000145399/0800\nDE89370400440532013000');

	// pokladna bez čísla účtu
	await page.goto('/nastaveni/ucty/novy');
	await page.getByLabel('Název').fill('Hlavní pokladna');
	await page.getByLabel('Typ').selectOption('cash');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByRole('row', { name: /Hlavní pokladna/ })).toContainText('pokladna');
});

test('přijatá faktura s DPH: rozpracovaná → zaevidovaná → úhrada; účtenka s cenami vč. DPH', async ({ page }) => {
	await registerWithBank(page, 'Přijaté Doklady');
	await page.getByTestId('menu-expenses').click();
	await expect(page.getByRole('heading', { name: 'Přijaté doklady' })).toBeVisible();

	await page.getByTestId('new-received').click();
	await page.getByTestId('inline-supplier').getByLabel('Název / jméno').fill('Alza.cz a.s.');
	await page.getByLabel('Variabilní symbol').fill('20260042');
	await page.getByText('Bankovní spojení dodavatele a symboly').click();
	await page.getByLabel('Číslo účtu').fill('2800000000');
	await page.getByLabel('Kód banky').fill('2010');
	await page.locator('[name="items[0][name]"]').fill('Monitor');
	await page.locator('[name="items[0][unitPrice]"]').fill('4999');
	await page.getByRole('button', { name: 'Přidat položku' }).click();
	await page.locator('[name="items[1][name]"]').fill('Kniha');
	await page.locator('[name="items[1][quantity]"]').fill('2');
	await page.locator('[name="items[1][unitPrice]"]').fill('250');
	await page.locator('[name="items[1][vatRate]"]').selectOption('12');
	await expect(page.getByTestId('live-total')).toHaveText(/6\s608,79/);
	// bez čísla dodavatele nejde zaevidovat – zobrazí se chyba
	await page.getByRole('button', { name: 'Uložit a zaevidovat' }).click();
	await expect(page.getByRole('alert')).toContainText('číslo dokladu dodavatele');
	// rozpracovaný (ke schválení)
	await page.getByRole('button', { name: 'Uložit rozpracovaný' }).click();
	await expect(page.getByTestId('draft-hint')).toBeVisible();
	await expect(page.getByTestId('received-total')).toHaveText(/6\s608,79\s*Kč/);
	await expect(page.getByTestId('vat-summary')).toContainText('12 %');

	await expect(page.getByTestId('no-original')).toBeVisible();
	// příloha (scan) v detailu → náhled
	await page.getByTestId('attachments').getByLabel('Přidat přílohu').setInputFiles('fixtures/faktura-dodavatele.pdf');
	await page.getByTestId('attachments').getByRole('button', { name: 'Nahrát' }).click();
	await expect(page.getByTestId('attachment')).toHaveCount(1);
	await expect(page.getByTestId('attachment-preview').locator('iframe')).toBeVisible();
	await expect(page.getByTestId('no-original')).toHaveCount(0);
	const response = await page.request.get(await page.getByTestId('attachment').getByRole('link').first().getAttribute('href') ?? '');
	expect(response.headers()['content-type']).toBe('application/pdf');
	// fotka z iPhonu (HEIC): image má Imagick, takže ji formulář nabízí a uloží se jako JPG
	const upload = page.getByTestId('attachments').getByLabel('Přidat přílohu');
	await expect(upload).toHaveAttribute('accept', /\.heic/);
	await upload.setInputFiles('fixtures/IMG_0001.HEIC');
	await page.getByTestId('attachments').getByRole('button', { name: 'Nahrát' }).click();
	await expect(page.getByTestId('attachment')).toHaveCount(2);
	await expect(page.getByTestId('attachment').nth(1)).toContainText('IMG_0001.jpg');
	const photo = await page.request.get(await page.getByTestId('attachment').nth(1).getByRole('link').first().getAttribute('href') ?? '');
	expect(photo.headers()['content-type']).toBe('image/jpeg');

	await page.getByTestId('edit-received').click();
	await page.getByLabel('Číslo dokladu dodavatele').fill('FV-2026-0042');
	await page.getByRole('button', { name: 'Uložit a zaevidovat' }).click();
	await expect(page.getByTestId('received-number')).toHaveText('Přijatá faktura 2621000001');
	await expect(page.getByTestId('supplier-number')).toHaveText('FV-2026-0042');
	await expect(page.getByTestId('supplier-account')).toHaveText('2800000000/2010');
	await expect(page.getByTestId('payment-qr').locator('svg')).toBeVisible();

	// úhrada
	await page.getByTestId('add-payment').click();
	await expect(page.locator('#payment-dialog').getByLabel('Částka')).toHaveValue('6608,79');
	await page.locator('#payment-dialog').getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByTestId('received-badges')).toContainText('zaplaceno');

	// účtenka: ceny včetně DPH
	await page.goto('/prijate-doklady');
	await page.getByTestId('new-receipt').click();
	await page.getByTestId('inline-supplier').getByLabel('Název / jméno').fill('Kavárna U Rohu');
	await page.getByLabel('Ceny včetně DPH').check();
	await page.locator('[name="items[0][name]"]').fill('Občerstvení');
	await page.locator('[name="items[0][unitPrice]"]').fill('121');
	await page.locator('[name="items[0][vatRate]"]').selectOption('12');
	await page.getByRole('button', { name: 'Uložit a zaevidovat' }).click();
	await expect(page.getByTestId('received-number')).toHaveText('Účtenka 2621000002');
	await expect(page.getByTestId('received-total')).toHaveText(/121,00\s*Kč/);
	// účtenka hotově: uhrazená rovnou datem nákupu
	await expect(page.getByTestId('received-badges')).toContainText('zaplaceno');

	await page.goto('/prijate-doklady');
	await expect(page.getByTestId('received-table').locator('tbody tr')).toHaveCount(2);
});

test('import přijaté faktury z ISDOC: zaevidovaná s DPH, ISDOC v příloze', async ({ page }) => {
	await registerWithBank(page, 'Jana Importní', '12345678');
	await page.goto('/prijate-doklady');
	await page.getByTestId('import-received').click();
	await expect(page.getByLabel('Doklady')).toHaveValue('received');
	await page.getByLabel('Soubory dokladů').setInputFiles('fixtures/prijata-faktura-dph.isdoc');
	page.once('dialog', (dialog) => dialog.accept());
	await page.getByRole('button', { name: 'Importovat' }).click();
	await expect(page.locator('[data-testid="import-row"][data-status="imported"]')).toHaveCount(1);
	await page.locator('[data-testid="import-row"] a').first().click();
	await expect(page.getByTestId('received-number')).toHaveText('Přijatá faktura 2621000001');
	await expect(page.getByTestId('received-total')).toHaveText(/6\s608,79\s*Kč/);
	await expect(page.getByTestId('attachment')).toContainText('prijata-faktura-dph.isdoc');
});

test('odchozí platba z výpisu → přijatý doklad z pohybu, spárovaný', async ({ page }) => {
	await registerWithBank(page, 'Kvído Výdajový');
	await page.goto('/banka');
	await page.getByTestId('bank-import').click();
	await page.locator('#import-dialog').getByLabel('Soubor výpisu').setInputFiles('fixtures/abo-mbank.gpc');
	await page.locator('#import-dialog').getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByTestId('bank-transaction')).toHaveCount(5);
	// odchozí platba 1 250,50 Kč
	await page.locator('[data-testid="bank-transaction"][data-amount="-1250.50"] a').first().click();
	await expect(page.getByTestId('bank-detail-status')).toContainText('nespárováno');
	await page.getByTestId('bank-create-received').click();
	await expect(page.getByTestId('from-transaction')).toBeVisible();
	await expect(page.getByTestId('live-total')).toHaveText(/1\s250,50/);
	await page.getByLabel('Číslo dokladu dodavatele').fill('FA-777');
	await page.getByRole('button', { name: 'Uložit a zaevidovat' }).click();
	await expect(page.getByTestId('received-number')).toHaveText('Přijatá faktura 2621000001');
	await expect(page.getByTestId('received-badges')).toContainText('zaplaceno');
	await expect(page.getByTestId('payments')).toContainText('z výpisu');
});

test('ostatní platby: zařazení pohybu do kategorie, pravidlo z pohybu, návrh pravidla', async ({ page }) => {
	await registerWithBank(page, 'Kvído Pravidlový');
	await page.goto('/banka');
	await page.getByTestId('bank-import').click();
	await page.locator('#import-dialog').getByLabel('Soubor výpisu').setInputFiles('fixtures/abo-mbank.gpc');
	await page.locator('#import-dialog').getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByTestId('bank-transaction')).toHaveCount(5);

	// příchozí vratka → ručně „Ostatní příjmy“
	await page.getByRole('link', { name: 'STORNO ODCHOZÍ PLATB' }).click();
	await page.getByTestId('bank-categorize').getByLabel('Kategorie').selectOption({ label: 'Ostatní příjmy' });
	await page.getByTestId('bank-categorize').getByLabel('Poznámka').fill('vratka');
	await page.getByRole('button', { name: 'Zařadit' }).click();
	await expect(page.getByTestId('bank-detail-status')).toContainText('zařazeno');
	await expect(page.getByTestId('bank-category')).toContainText('Ostatní příjmy');

	// odchozí platba → Vytvořit pravidlo (předvyplněné z pohybu) → Použít na nespárované
	await page.goto('/banka');
	await page.locator('[data-testid="bank-transaction"][data-amount="-1250.50"] a').first().click();
	await page.getByTestId('bank-create-rule').click();
	await expect(page.getByLabel('Směr')).toHaveValue('out');
	await page.getByLabel('Zařadit do kategorie').selectOption({ label: 'Provozní režie' });
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByTestId('rule-row')).toHaveCount(1);
	await page.getByTestId('rules-apply').click();
	await expect(page.getByText('Pravidla zařadila 1 z')).toBeVisible();
	await page.goto('/banka?status=categorized');
	await expect(page.getByTestId('bank-category-name')).toHaveCount(2);

	// návrh pravidla: daň z příjmů (FÚ, předčíslí 721)
	await page.goto('/nastaveni/pravidla');
	await page.getByTestId('rule-templates').getByRole('link', { name: 'Daň z příjmů (finanční úřad)' }).click();
	await expect(page.getByLabel('Protiúčet')).toHaveValue('721-*');
	await expect(page.getByLabel('Zařadit do kategorie').locator('option:checked')).toHaveText('Daň z příjmů');
	await expect(page.getByLabel('Směr')).toHaveValue('any'); // platba i vratka

	// směr proti kategorii nejde uložit; „příchozí i odchozí“ s výdajovou kategorií upozorní při uložení i po použití
	await page.goto('/nastaveni/pravidla/nove');
	await page.getByLabel('Název').fill('Osobní účet');
	await page.getByLabel('Zařadit do kategorie').selectOption({ label: 'Osobní výběr' });
	await page.getByLabel('Směr').selectOption('in');
	await page.getByLabel('Částka od').fill('1');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('Směr pravidla neodpovídá kategorii „Osobní výběr“')).toBeVisible();
	await page.getByLabel('Směr').selectOption('any');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.locator('.flash-warning')).toContainText('Kategorie „Osobní výběr“ je jen pro výdaje');
	await page.getByTestId('rules-apply').click();
	await expect(page.locator('.flash-warning')).toContainText('vyhověly pravidlu, ale nezařadily se');
	await expect(page.locator('.flash-warning')).toContainText('Pravidla: Osobní účet.');
});

test('příjmy a výdaje: přehled podle kategorií, peněžní deník, export CSV a PDF', async ({ page }) => {
	await registerWithBank(page, 'Deník Testový');
	// příjem: faktura 10 000 uhrazená
	await createDraft(page, 'Klient s.r.o.', [{ name: 'Vývoj', quantity: '10', unitPrice: '1000' }]);
	await issueFromEditor(page, '2611000001');
	await page.getByTestId('mark-paid').click();
	await expect(page.getByTestId('invoice-badges')).toContainText('zaplaceno');
	// výdaj: účtenka hotově 605 Kč (software)
	await page.goto('/prijate-doklady/novy?type=receipt');
	await page.getByTestId('inline-supplier').getByLabel('Název / jméno').fill('Obchod');
	await page.getByLabel('Kategorie', { exact: true }).selectOption({ label: 'Software a služby online' });
	await page.getByLabel('Ceny včetně DPH').check();
	await page.locator('[name="items[0][name]"]').fill('Licence');
	await page.locator('[name="items[0][unitPrice]"]').fill('605');
	await page.getByRole('button', { name: 'Uložit a zaevidovat' }).click();
	await expect(page.getByTestId('received-badges')).toContainText('zaplaceno');

	await page.getByTestId('menu-finance').click();
	await expect(page.getByTestId('total-income')).toHaveText(/10\s000,00\s*Kč/);
	await expect(page.getByTestId('total-expense')).toHaveText(/605,00\s*Kč/);
	await expect(page.getByTestId('total-result')).toHaveText(/9\s395,00\s*Kč/);
	await expect(page.getByTestId('finance-expense').getByTestId('stats-line')).toContainText('Software a služby online');

	await page.getByTestId('finance-journal').click();
	await expect(page.getByTestId('journal-row')).toHaveCount(2);
	await expect(page.getByTestId('journal-totals')).toContainText(/10\s000,00/);
	const csv = await page.request.get(await page.getByTestId('journal-csv').getAttribute('href') ?? '');
	expect(csv.headers()['content-type']).toContain('text/csv');
	expect(await csv.text()).toContain('Licence');
	const pdf = await page.request.get(await page.getByTestId('journal-pdf').getAttribute('href') ?? '');
	expect(pdf.headers()['content-type']).toBe('application/pdf');
	expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
});
