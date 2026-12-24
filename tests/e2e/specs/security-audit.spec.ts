import { expect, test } from '@playwright/test';
import { login, registerWithBank } from '../support/app';

// Bezpečnostní chování webového UI.

test('registrační formulář nejde odeslat mimo stránku registrace (obejití vypnuté registrace)', async ({ page }) => {
	await page.goto('/registrace');
	const token = await page.locator('form input[name="_token_"]').first().inputValue();
	const response = await page.request.post('/prihlaseni?do=signUpUserForm-submit', {
		form: { name: 'Útočník', email: 'utok@example.invalid', password: 'heslo-heslo-123', _token_: token, send: 'Pokračovat' },
		maxRedirects: 0,
	});
	expect(response.status()).toBe(404);
	// ARES signál registrace také ne
	expect((await page.request.get('/prihlaseni?do=aresLookup&ico=27074358')).status()).toBe(404);
});

test('odhlásit všude ukončí i druhé přihlášení – i mimo zabezpečenou část (souhlas OAuth, přihlášení)', async ({ browser }) => {
	const first = await browser.newContext();
	const second = await browser.newContext();
	const a = await first.newPage();
	const b = await second.newPage();
	const email = await registerWithBank(a);
	await login(b, email, 'heslo-heslo-123');
	// přihlášený na /prihlaseni přesměruje na přehled
	await a.goto('/prihlaseni');
	await expect(a.getByRole('heading', { name: 'Přehled' })).toBeVisible();

	await b.goto('/ucet');
	b.once('dialog', (dialog) => void dialog.accept());
	await b.getByRole('link', { name: 'Odhlásit všude' }).click();
	await expect(b.getByRole('button', { name: 'Přihlásit se' })).toBeVisible();
	// stará session prvního prohlížeče už neplatí ani pro stránky mimo SecuredPresenter
	await a.goto('/prihlaseni');
	await expect(a.getByRole('button', { name: 'Přihlásit se' })).toBeVisible();
	await a.goto('/oauth/authorize?response_type=code&client_id=neexistuje');
	await expect(a.getByRole('heading', { name: 'Přehled' })).toHaveCount(0);
	await first.close();
	await second.close();
});

test('odhlášení odkazem z cizí stránky se ignoruje (logout CSRF), zadaná adresa funguje', async ({ page }) => {
	await login(page);
	const crossSite = await page.request.get('/odhlaseni', { headers: { 'Sec-Fetch-Site': 'cross-site' }, maxRedirects: 0 });
	expect(crossSite.status()).toBe(302);
	await page.goto('/');
	await expect(page.getByRole('heading', { name: 'Přehled' })).toBeVisible();
	// adresa zadaná ručně (Sec-Fetch-Site: none) odhlásí
	await page.goto('/odhlaseni');
	await expect(page.getByRole('button', { name: 'Přihlásit se' })).toBeVisible();
});

test('API, MCP a OAuth metadata nezakládají session (soubor session pro každý požadavek); web ano', async ({ request }) => {
	for (const path of ['/api/v1/openapi.json', '/mcp', '/.well-known/oauth-authorization-server']) {
		const response = await request.get(path);
		const cookies = response.headersArray().filter((h) => h.name.toLowerCase() === 'set-cookie').map((h) => h.value);
		expect(cookies.some((c) => c.startsWith('fakturace=')), path).toBe(false);
	}
	const page = await request.get('/prihlaseni');
	expect(page.headersArray().some((h) => h.name.toLowerCase() === 'set-cookie' && h.value.startsWith('fakturace='))).toBe(true);
});
