import { expect, test, type Page } from '@playwright/test';
import { createDraft, login } from './support/app';

// Screenshoty uživatelské nápovědy (docs/user/screenshots, 1280 px) ze seed dat – make docs.
const dir = process.env.SCREENSHOT_DIR ?? '/screenshots';
const shot = (page: Page, name: string) => page.screenshot({ path: `${dir}/${name}.png`, fullPage: true });

test.describe.configure({ mode: 'serial' });

test('screenshoty obrazovek', async ({ page }) => {
	await page.goto('/prihlaseni');
	await shot(page, 'prihlaseni--formular');
	await page.goto('/registrace');
	await shot(page, 'registrace--krok-1');

	await login(page);
	await shot(page, 'prehled--prazdny');

	await createDraft(page, 'ACME s.r.o.', [
		{ name: 'Vývoj webové aplikace', quantity: '24', unitPrice: '1 200' },
		{ name: 'Správa serveru', quantity: '1', unitPrice: '1 500' },
		{ name: 'Doména fakturace.example', quantity: '1', unitPrice: '290' },
	]);
	await page.getByTestId('contact-select').selectOption({ label: 'ACME s.r.o. (27082440)' });
	await shot(page, 'faktura-editor--polozky');
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	await expect(page.locator('#issue-dialog')).toBeVisible();
	await shot(page, 'faktura-detail--vystaveni');
	await page.locator('#issue-dialog').getByRole('button', { name: 'Vystavit fakturu' }).click();
	await expect(page.getByTestId('invoice-number')).toContainText('2611000001');
	await shot(page, 'faktura-detail--vystavena');
	await page.getByTestId('add-payment').click();
	await page.locator('#payment-dialog').getByLabel('Částka').fill('10000');
	await shot(page, 'platby--pridat');
	await page.locator('#payment-dialog').getByRole('button', { name: 'Zaznamenat platbu' }).click();
	await expect(page.getByTestId('invoice-badges')).toContainText('částečně');
	await shot(page, 'platby--castecne');
	await page.getByTestId('more-actions').click();
	await page.getByTestId('cancel-button').click();
	await shot(page, 'faktura-detail--storno');
	await page.keyboard.press('Escape');

	// e-maily: nastavení SMTP (seed má Mailpit), šablona s náhledem, dialog odeslání, odemknutí odeslané faktury
	await page.goto('/nastaveni/emaily');
	await shot(page, 'nastaveni-emaily--smtp');
	await page.getByTestId('mail-template-invoice_issued').click();
	await page.getByTestId('mail-template-preview').click();
	await expect(page.getByTestId('mail-preview').frameLocator('iframe').locator('body')).toContainText('Dobrý den');
	// sandboxovaný iframe se do screenshotu nevykreslí – ukázat textovou verzi náhledu
	await page.getByTestId('mail-preview').getByRole('button', { name: 'Text' }).click();
	await shot(page, 'nastaveni-emaily--sablona');
	await page.goto('/faktury');
	await page.getByRole('link', { name: '2611000001' }).click();
	await page.getByTestId('send-button').click();
	await expect(page.getByTestId('send-dialog')).toBeVisible();
	await shot(page, 'faktura-detail--odeslat');
	await page.getByTestId('send-dialog').getByTestId('send-submit').click();
	await expect(page.getByTestId('invoice-locked')).toBeVisible();
	await page.getByTestId('unlock-button').click();
	await expect(page.getByTestId('unlock-dialog')).toBeVisible();
	await shot(page, 'faktura-detail--odemknout');
	await page.keyboard.press('Escape');

	await page.goto('/faktury');
	await shot(page, 'faktury--seznam');

	// výzva k úhradě s obdobím předplatného
	await page.goto('/vyzvy/nova');
	await page.getByTestId('contact-select').selectOption({ label: 'ACME s.r.o. (27082440)' });
	await page.locator('[name="items[0][name]"]').fill('Předplatné podpory – duben');
	await page.locator('[name="items[0][unitPrice]"]').fill('4 500');
	await page.getByLabel('Období od').fill('2026-04-01');
	await page.getByLabel('Období do').fill('2026-04-30');
	await shot(page, 'vyzva-editor--obdobi');
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	await page.locator('#issue-dialog').getByRole('button', { name: 'Vystavit výzvu' }).click();
	await expect(page.getByTestId('invoice-number')).toContainText('Výzva k úhradě');
	await shot(page, 'vyzva-detail--vystavena');
	await page.goto('/vyzvy');
	await shot(page, 'vyzvy--seznam');

	// pravidelný doklad (měsíční výzva) s náhledem období
	await page.goto('/pravidelne/nova');
	const recurring = page.getByTestId('recurring-form');
	await recurring.getByLabel('Název šablony').fill('Podpora ACME');
	await recurring.getByLabel('Odběratel').selectOption({ label: 'ACME s.r.o. (27082440)' });
	await recurring.getByLabel('Začátek prvního období').fill('2026-04-01');
	await recurring.getByLabel('Posun vystavení (dní)').fill('5');
	await page.locator('[name="items[0][name]"]').fill('Podpora {mesic} {rok}');
	await page.locator('[name="items[0][unitPrice]"]').fill('4 500');
	await page.getByTestId('recurring-save').click();
	await expect(page.getByTestId('recurring-preview')).toBeVisible();
	await shot(page, 'pravidelny-doklad--detail');
	await page.goto('/');
	await shot(page, 'prehled--faktury');
	await page.goto('/kontakty');
	await shot(page, 'kontakty--seznam');
	await page.goto('/kontakty/novy');
	await shot(page, 'kontakty--novy');

	for (const [url, name] of [
		['/nastaveni/firma', 'nastaveni-firma--udaje'],
		['/nastaveni/firma/dph/nova', 'nastaveni-firma--dph-nova'],
		['/nastaveni/ucty', 'nastaveni-ucty--seznam'],
		['/nastaveni/ucty/novy', 'nastaveni-ucty--novy'],
		['/nastaveni/jednotky', 'nastaveni-jednotky--seznam'],
		['/nastaveni/zpusoby-uhrady', 'nastaveni-zpusoby-uhrady--seznam'],
		['/nastaveni/kategorie', 'kategorie--seznam'],
		['/nastaveni/kategorie/nova', 'kategorie--nova'],
		['/nastaveni/pravidla/nove?template=income_tax', 'pravidla--nove'],
		['/nastaveni/rady', 'ciselne-rady--seznam'],
		['/ucet', 'ucet--firmy-a-heslo'],
		['/ucet/aplikace', 'aplikace--prehled'],
		['/ucet/aplikace/nova', 'aplikace--nova'],
		['/ucet/opravneni', 'opravneni--seznam'],
		['/ucet/zabezpeceni', 'zabezpeceni--prehled'],
	] as const) {
		await page.goto(url);
		await shot(page, name);
	}
	await page.goto('/nastaveni/rady');
	await page.getByTestId('series-table').getByRole('link').first().click();
	await shot(page, 'ciselne-rady--detail');

	// zabezpečení: zapnutí TOTP (QR kód – jen náhled, demo účet ho nezapne), kontakt z ARES
	await page.goto('/ucet/zabezpeceni?setup=1');
	await expect(page.getByTestId('totp-qr')).toBeVisible();
	await shot(page, 'zabezpeceni--zapnuti-totp');
	await page.goto('/kontakty/novy');
	await page.getByLabel('IČO').fill('12345679');
	await page.getByRole('button', { name: 'Načíst z ARES' }).click();
	await expect(page.getByLabel('Název / jméno')).toHaveValue('Ukázka Rejstříku s.r.o.');
	await shot(page, 'kontakty--ares');

	// daňový přehled (seed + částečně zaplacená faktura výše)
	await page.goto('/dane');
	await shot(page, 'danovy-prehled--bez-profilu');
	const form = page.getByTestId('profile-form');
	await form.getByLabel('Počet dětí').fill('1');
	await form.getByLabel('Penzijní spoření (DPS)').fill('24 000');
	await form.getByTestId('month-chip-1').click();
	await form.getByTestId('month-chip-2').click();
	await form.getByLabel('Důvod vedlejší činnosti').selectOption({ label: 'zaměstnání' });
	await shot(page, 'danovy-prehled--profil');
	await form.getByTestId('profile-save').click();
	await expect(page.getByTestId('tax-result')).toBeVisible();
	await shot(page, 'danovy-prehled--vysledek');
	await page.getByTestId('parameters-button').click();
	await expect(page.locator('#parameters-dialog')).toBeVisible();
	await shot(page, 'danovy-prehled--parametry');
	await page.keyboard.press('Escape');
	// právnická osoba (dočasně přepnutá právní forma demo firmy)
	const setLegalForm = async (label: string) => {
		await page.goto('/nastaveni/firma');
		await page.getByLabel('Právní forma').selectOption({ label });
		await page.getByRole('button', { name: 'Uložit' }).click();
		await expect(page.getByText('Uloženo.')).toBeVisible();
	};
	await setLegalForm('Právnická osoba');
	await page.goto('/dane');
	await expect(page.getByTestId('entity-info')).toBeVisible();
	await shot(page, 'danovy-prehled--pravnicka-osoba');
	await setLegalForm('Fyzická osoba');

	// banka: import fiktivního výpisu ABO k demo účtu, pohyby, přiřazení k faktuře
	await page.goto('/banka');
	await page.getByTestId('bank-import').click();
	await page.locator('#import-dialog').getByLabel('Soubor výpisu').setInputFiles('fixtures/abo-mbank.gpc');
	await shot(page, 'banka--import');
	await page.locator('#import-dialog').getByRole('button', { name: 'Importovat' }).click();
	await expect(page.getByTestId('bank-transaction')).toHaveCount(5);
	await shot(page, 'banka--pohyby');
	await page.locator('[data-testid="bank-transaction"][data-vs="2611000001"] a').first().click();
	await expect(page.getByTestId('bank-candidates')).toBeVisible();
	await shot(page, 'banka--prirazeni');

	// migrace: náhled a výsledek importu fiktivního exportu ISDOC (dodavatel = demo firma), převzatá faktura
	await page.goto('/migrace');
	await page.getByLabel('Soubory dokladů').setInputFiles(['fixtures/export.zip', 'fixtures/dobropis-2511000043.isdoc']);
	await page.getByRole('button', { name: 'Zkontrolovat' }).click();
	await expect(page.getByTestId('import-result')).toBeVisible();
	await shot(page, 'migrace--nahled');
	page.once('dialog', (dialog) => dialog.accept());
	await page.getByRole('button', { name: 'Importovat' }).click();
	await expect(page.locator('[data-testid="import-row"][data-status="imported"]')).toHaveCount(3);
	await shot(page, 'migrace--vysledek');
	await page.locator('[data-testid="import-row"][data-number="2511000041"] a').click();
	await expect(page.getByTestId('invoice-imported')).toBeVisible();
	await shot(page, 'migrace--faktura');

	// přijaté doklady: editor s DPH, detail, seznam
	await page.goto('/prijate-doklady/novy');
	await page.getByTestId('inline-supplier').getByLabel('Název / jméno').fill('Alza.cz a.s.');
	await page.getByTestId('inline-supplier').getByLabel('IČO').fill('27082440');
	await page.getByLabel('Číslo dokladu dodavatele').fill('2402119876');
	await page.getByLabel('Variabilní symbol').fill('2402119876');
	await page.getByLabel('Kategorie', { exact: true }).selectOption({ label: 'Materiál a zboží' });
	await page.locator('[name="items[0][name]"]').fill('Monitor 27"');
	await page.locator('[name="items[0][unitPrice]"]').fill('4 999');
	await page.getByRole('button', { name: 'Přidat položku' }).click();
	await page.locator('[name="items[1][name]"]').fill('Kniha Domain-Driven Design');
	await page.locator('[name="items[1][unitPrice]"]').fill('890');
	await page.locator('[name="items[1][vatRate]"]').selectOption('0');
	await page.getByTestId('files').getByLabel('Přílohy').setInputFiles('fixtures/faktura-dodavatele.pdf');
	await shot(page, 'prijate-doklady--editor');
	await page.getByRole('button', { name: 'Uložit a zaevidovat' }).click();
	await expect(page.getByTestId('received-number')).toBeVisible();
	await shot(page, 'prijate-doklady--detail');

	// obrazovky s historií: druhý demo účet s fakturami, výdaji a platbami za 12 měsíců (reset-db.php)
	await page.context().clearCookies();
	await login(page, 'demo-historie@example.invalid');
	await page.goto('/prijate-doklady');
	await shot(page, 'prijate-doklady--seznam');
	await page.goto('/prijmy-a-vydaje?year=2025');
	await shot(page, 'prijmy-a-vydaje--prehled');
	await page.goto('/penezni-denik?year=2026&month=2');
	await shot(page, 'prijmy-a-vydaje--denik');
	await page.goto('/nastaveni/pravidla');
	await shot(page, 'pravidla--seznam');
	await page.goto('/banka?status=categorized');
	await shot(page, 'banka--zarazene');

	// DPH: druhá firma demo účtu je plátce (čtvrtletně) – registrace, editor, detail, přehled
	await page.getByTestId('company-switcher').click();
	await page.getByRole('link', { name: 'Nováková Design s.r.o.' }).click();
	await page.goto('/nastaveni/firma');
	await page.getByTestId('vat-registrations').scrollIntoViewIfNeeded();
	await page.getByTestId('vat-registrations').screenshot({ path: `${dir}/dph--registrace.png` });
	await page.goto('/faktury');
	await page.getByRole('link', { name: /2611/ }).first().click();
	await shot(page, 'dph--faktura-detail');
	await page.goto('/faktury/nova');
	await page.getByTestId('inline-customer').getByLabel('Název / jméno').fill('Kavárna Na Rohu s.r.o.');
	await page.locator('[name="items[0][name]"]').fill('Návrh jídelního lístku');
	await page.locator('[name="items[0][unitPrice]"]').fill('6 000');
	await shot(page, 'dph--faktura-editor');
	await page.goto('/dph?period=2026-Q1');
	await shot(page, 'dph--prehled');
});
