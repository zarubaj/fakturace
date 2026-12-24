import { expect, test, type Page } from '@playwright/test';
import { login, serverTime, totp, uniqueEmail, virtualAuthenticator } from '../support/app';

// WebAuthn (passkey) vyžaduje zabezpečený kontext – E2E běží po HTTP na http://app-e2e. Příznak respektuje jen plné
// Chromium (nový headless), ne výchozí chromium-headless-shell (ten zůstává pro ostatní testy a screenshoty).
test.use({ channel: 'chromium', launchOptions: { args: ['--unsafely-treat-insecure-origin-as-secure=http://app-e2e'] } });

/** nový uživatel (registrace, firma s IČO z ARES) – vrací e-mail */
async function register(page: Page): Promise<string> {
	const email = uniqueEmail('sec');
	await page.goto('/registrace');
	await page.getByLabel('Jméno a příjmení').fill('Jana Ukázková');
	await page.getByLabel('E-mail').fill(email);
	await page.getByLabel('Heslo').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Pokračovat' }).click();
	// 2. krok: údaje firmy z ARES podle IČO (fixtura fyzické osoby)
	await page.getByLabel('IČO').fill('87654326');
	await page.getByRole('button', { name: 'Načíst z ARES' }).click();
	await expect(page.getByLabel('Jméno a příjmení / název')).toHaveValue('Jana Ukázková');
	await expect(page.getByLabel('Ulice a číslo')).toHaveValue('Lhotka 12');
	await expect(page.getByLabel('PSČ')).toHaveValue('074 01');
	await page.getByRole('button', { name: 'Založit účet' }).click();
	await expect(page.getByText('Účet je založený')).toBeVisible();
	return email;
}

test('ARES: kontakt podle IČO, neplatné a neexistující IČO, odběratel v editoru faktury', async ({ page }) => {
	await login(page);
	await page.goto('/kontakty/novy');
	const ico = page.getByLabel('IČO');
	await ico.fill('12345678');
	await page.getByRole('button', { name: 'Načíst z ARES' }).click();
	await expect(page.getByText('IČO nemá platnou kontrolní číslici.')).toBeVisible();
	await ico.fill('00006947');
	await ico.press('Enter');
	await expect(page.getByText('Subjekt s tímto IČO v ARES není.')).toBeVisible();
	await ico.fill('12345679');
	await page.getByRole('button', { name: 'Načíst z ARES' }).click();
	await expect(page.getByText('Údaje načtené z ARES')).toBeVisible();
	await expect(page.getByLabel('Název / jméno')).toHaveValue('Ukázka Rejstříku s.r.o.');
	await expect(page.getByLabel('DIČ')).toHaveValue('CZ12345679');
	await expect(page.getByLabel('Ulice a číslo')).toHaveValue('Evropská 370/15a');
	await expect(page.getByLabel('Město')).toHaveValue('Praha 6');
	await expect(page.getByLabel('PSČ')).toHaveValue('160 00');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByTestId('contact-table')).toContainText('Ukázka Rejstříku s.r.o.');

	// inline odběratel v editoru faktury
	await page.goto('/faktury/nova');
	const customer = page.getByTestId('inline-customer');
	await customer.getByLabel('IČO').fill('87654326');
	await customer.getByRole('button', { name: 'Načíst z ARES' }).click();
	await expect(customer.getByLabel('Název / jméno')).toHaveValue('Jana Ukázková');
	await expect(customer.getByLabel('Město')).toHaveValue('Dolní Lhota');
});

test('TOTP: zapnutí přes QR kód, přihlášení s kódem z aplikace a záložním kódem, vypnutí heslem', async ({ page }) => {
	const email = await register(page);
	await page.goto('/ucet/zabezpeceni');
	await page.getByRole('link', { name: 'Zapnout dvoufázové ověření' }).click();
	await expect(page.getByTestId('totp-qr').locator('svg')).toBeVisible();
	const secret = (await page.getByTestId('totp-secret').textContent()) ?? '';
	await page.getByLabel('Kód z aplikace').fill(totp(secret) === '000000' ? '111111' : '000000');
	// zapnutí potvrzuje i heslo (ukradená session by jinak zamkla majitele mimo účet)
	await page.locator('#frm-totpEnableForm').getByLabel('Potvrďte heslem').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Ověřit a zapnout' }).click();
	await expect(page.getByText('Kód není správný')).toBeVisible();
	// po chybě zůstává stejný klíč
	await expect(page.getByTestId('totp-secret')).toHaveText(secret);
	await page.getByLabel('Kód z aplikace').fill(totp(secret));
	await page.locator('#frm-totpEnableForm').getByLabel('Potvrďte heslem').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Ověřit a zapnout' }).click();
	await expect(page.getByText('Dvoufázové ověření je zapnuté.')).toBeVisible();
	const codes = (await page.getByTestId('recovery-codes').locator('li').allTextContents()).map((c) => c.trim());
	expect(codes).toHaveLength(10);
	// záložní kódy jsou vidět jen jednou
	await page.reload();
	await expect(page.getByTestId('recovery-codes')).toHaveCount(0);
	await expect(page.getByText('Nepoužitých záložních kódů: 10.')).toBeVisible();

	// přihlášení: heslo → kód (kód z kroku zapnutí už použít nejde, další krok ano – server má pevný čas)
	await page.getByRole('link', { name: 'Odhlásit' }).click();
	await page.getByLabel('E-mail').fill(email);
	await page.getByLabel('Heslo').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Přihlásit se' }).click();
	await expect(page.getByRole('heading', { name: 'Dvoufázové ověření' })).toBeVisible();
	await page.getByLabel('Kód z aplikace nebo záložní kód').fill(totp(secret));
	await page.getByRole('button', { name: 'Ověřit a přihlásit' }).click();
	await expect(page.getByText('Kód není správný nebo už byl použit.')).toBeVisible();
	await page.getByLabel('Kód z aplikace nebo záložní kód').fill(totp(secret, serverTime + 30));
	await page.getByRole('button', { name: 'Ověřit a přihlásit' }).click();
	await expect(page.getByRole('heading', { name: 'Přehled' })).toBeVisible();

	// záložní kód
	await page.getByRole('link', { name: 'Odhlásit' }).click();
	await page.getByLabel('E-mail').fill(email);
	await page.getByLabel('Heslo').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Přihlásit se' }).click();
	await page.getByLabel('Kód z aplikace nebo záložní kód').fill(codes[0]);
	await page.getByRole('button', { name: 'Ověřit a přihlásit' }).click();
	await expect(page.getByRole('heading', { name: 'Přehled' })).toBeVisible();

	// vypnutí heslem
	await page.goto('/ucet/zabezpeceni');
	await expect(page.getByText('Nepoužitých záložních kódů: 9.')).toBeVisible();
	await page.getByText('Vypnout dvoufázové ověření').first().click();
	const disable = page.locator('form#frm-totpDisableForm');
	await disable.getByLabel('Potvrďte heslem').fill('heslo-heslo-123');
	await disable.getByRole('button', { name: 'Vypnout dvoufázové ověření' }).click();
	await expect(page.getByText('Dvoufázové ověření je vypnuté.')).toBeVisible();
	await page.getByRole('link', { name: 'Odhlásit' }).click();
	await login(page, email, 'heslo-heslo-123');
});

test('passkey: přidání v Můj účet, přihlášení bez hesla, odebrání', async ({ page }) => {
	await virtualAuthenticator(page);
	await register(page);
	await page.goto('/ucet/zabezpeceni');
	await expect(page.getByText('Zatím nemáte žádný passkey.')).toBeVisible();
	// název je povinný ještě před dotazem prohlížeče
	await page.getByRole('button', { name: 'Přidat passkey' }).click();
	await expect(page.getByTestId('passkey-list')).toHaveCount(0);
	await page.getByLabel('Název passkey').fill('Notebook');
	// bez potvrzení heslem se prohlížeče nezeptá, se špatným heslem passkey nepřidá
	await page.getByRole('button', { name: 'Přidat passkey' }).click();
	await expect(page.getByTestId('passkey-list')).toHaveCount(0);
	const passkeyForm = page.locator('[data-passkey-form]');
	await passkeyForm.getByLabel('Potvrďte heslem').fill('spatne-heslo-1');
	await page.getByRole('button', { name: 'Přidat passkey' }).click();
	await expect(passkeyForm.getByText('Současné heslo není správné.')).toBeVisible();
	await expect(page.getByTestId('passkey-list')).toHaveCount(0);
	await passkeyForm.getByLabel('Potvrďte heslem').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Přidat passkey' }).click();
	await expect(page.getByText('Passkey „Notebook“ je přidaný.')).toBeVisible();
	await expect(page.getByTestId('passkey-list')).toContainText('Notebook');
	await expect(page.getByTestId('passkey-list')).toContainText('zatím nepoužit');

	await page.getByRole('link', { name: 'Odhlásit' }).click();
	await page.getByRole('button', { name: 'Použít passkey' }).click();
	await expect(page.getByRole('heading', { name: 'Přehled' })).toBeVisible();

	await page.goto('/ucet/zabezpeceni');
	await expect(page.getByTestId('passkey-list')).toContainText('naposledy použit');
	// odebrání potvrzuje heslo v dialogu; špatné heslo dialog znovu otevře s chybou
	await page.getByTestId('passkey-list').getByRole('button', { name: 'Odebrat' }).click();
	const removeDialog = page.getByTestId('passkey-remove-dialog');
	await removeDialog.getByLabel('Potvrďte heslem').fill('spatne-heslo');
	await removeDialog.getByRole('button', { name: 'Odebrat' }).click();
	await expect(removeDialog).toBeVisible();
	await expect(removeDialog.getByText('Současné heslo není správné.')).toBeVisible();
	await removeDialog.getByLabel('Potvrďte heslem').fill('heslo-heslo-123');
	await removeDialog.getByRole('button', { name: 'Odebrat' }).click();
	await expect(page.getByText('Passkey je odebraný.')).toBeVisible();

	// odebraný passkey (v authenticatoru zůstal) už nepřihlásí
	await page.getByRole('link', { name: 'Odhlásit' }).click();
	await page.getByRole('button', { name: 'Použít passkey' }).click();
	await expect(page.getByText('Tento passkey u nás není registrovaný')).toBeVisible();
});
