import { expect, test } from '@playwright/test';
import { createHash, randomBytes } from 'node:crypto';
import { demo, login } from '../support/app';

test('Aplikace: registrovaný klient, souhlas s přístupem, přidělená oprávnění a odvolání', async ({ page, request }) => {
	await login(page);
	await page.goto('/ucet/aplikace/nova');
	await page.getByLabel('Název').fill('E2E aplikace');
	await page.getByLabel('Redirect URI').fill('https://app.example.com/callback');
	await page.getByRole('button', { name: 'Uložit' }).click();
	const clientId = (await page.getByTestId('client-id').textContent())?.trim() ?? '';
	expect(clientId).toMatch(/^app_/);

	const verifier = randomBytes(32).toString('hex');
	const challenge = createHash('sha256').update(verifier).digest('base64url');
	const query = new URLSearchParams({
		response_type: 'code', client_id: clientId, redirect_uri: 'https://app.example.com/callback',
		scope: 'invoices:read', state: 's1', code_challenge: challenge, code_challenge_method: 'S256',
	});
	await page.goto('/oauth/authorize?' + query);
	await expect(page.getByTestId('oauth-app-name')).toHaveText('E2E aplikace');
	await expect(page.getByTestId('oauth-scopes')).toContainText('číst faktury');
	const redirect = page.waitForRequest((r) => r.url().startsWith('https://app.example.com/callback'));
	await page.route('https://app.example.com/**', (route) => route.fulfill({ body: 'ok' }));
	await page.getByRole('button', { name: 'Povolit přístup' }).click();
	const code = new URL((await redirect).url()).searchParams.get('code') ?? '';
	expect(code).not.toBe('');

	const token = await request.post('/oauth/token', { form: {
		grant_type: 'authorization_code', client_id: clientId, redirect_uri: 'https://app.example.com/callback', code, code_verifier: verifier,
	} });
	expect(token.status()).toBe(200);
	const accessToken = (await token.json()).access_token as string;
	expect((await request.get('/api/v1/companies', { headers: { Authorization: `Bearer ${accessToken}` } })).status()).toBe(200);

	await page.goto('/ucet/opravneni');
	await expect(page.getByTestId('grants-table')).toContainText('E2E aplikace');
	page.once('dialog', (d) => d.accept());
	await page.getByRole('link', { name: 'Odvolat' }).first().click();
	await expect(page.getByText('Přístup je odvolaný.')).toBeVisible();
	expect((await request.get('/api/v1/companies', { headers: { Authorization: `Bearer ${accessToken}` } })).status()).toBe(401);
});

test('CIMD klient mimo povolené zdroje dostane invalid_client', async ({ page }) => {
	await login(page);
	const query = new URLSearchParams({
		response_type: 'code', client_id: 'https://neznamy.example.net/client.json', redirect_uri: 'https://neznamy.example.net/cb',
		code_challenge: 'x'.repeat(43), code_challenge_method: 'S256',
	});
	await page.goto('/oauth/authorize?' + query);
	await expect(page.getByTestId('oauth-error')).toContainText('invalid_client');
});

test('CIMD klient bez přihlášení: nejdřív přihlášení (metadata se nestahují), pak ověření proti povoleným zdrojům', async ({ page }) => {
	const query = new URLSearchParams({
		response_type: 'code', client_id: 'https://neznamy.example.net/client.json', redirect_uri: 'https://neznamy.example.net/cb',
		code_challenge: 'x'.repeat(43), code_challenge_method: 'S256',
	});
	await page.goto('/oauth/authorize?' + query);
	await expect(page).toHaveURL(/\/prihlaseni/);
	await expect(page.getByTestId('oauth-error')).toHaveCount(0);
	await page.getByLabel('E-mail').fill(demo.email);
	await page.getByLabel('Heslo').fill(demo.password);
	await page.getByRole('button', { name: 'Přihlásit se' }).click();
	await expect(page).toHaveURL(/\/oauth\/authorize/);
	await expect(page.getByTestId('oauth-error')).toContainText('invalid_client');
});
