import { expect, test } from '@playwright/test';
import { demo, login, uniqueEmail } from '../support/app';

test('registrace vytvoří účet, uživatele a firmu s výchozími číselníky', async ({ page }) => {
	await page.goto('/registrace');
	await page.getByLabel('Jméno a příjmení').fill('Karel Nový');
	await page.getByLabel('E-mail').fill(uniqueEmail('reg'));
	await page.getByLabel('Heslo').fill('kratke');
	await page.getByRole('button', { name: 'Pokračovat' }).click();
	await expect(page.getByText('Heslo musí mít alespoň 10 znaků.')).toBeVisible();
	await page.getByLabel('Heslo').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Pokračovat' }).click();
	await expect(page.getByText('Krok 2 z 2')).toBeVisible();
	await page.getByLabel('Jméno a příjmení / název').fill('Karel Nový');
	await page.getByRole('button', { name: 'Založit účet' }).click();
	await expect(page.getByRole('heading', { name: 'Přehled' })).toBeVisible();
	await expect(page.getByTestId('company-switcher')).toContainText('Karel Nový');

	await page.goto('/nastaveni/jednotky');
	for (const unit of ['–', 'ks', 'h', 'měs.', 'rok']) {
		await expect(page.getByRole('cell', { name: unit, exact: true }).first()).toBeVisible();
	}
	await page.goto('/nastaveni/zpusoby-uhrady');
	await expect(page.getByRole('row', { name: /Převodem.*bez zaokrouhlení/ })).toBeVisible();
	await expect(page.getByRole('row', { name: /Hotově.*na celé koruny/ })).toBeVisible();
	await page.goto('/nastaveni/rady');
	await expect(page.getByTestId('series-table')).toContainText('{YY}11{NNNNNN}');
	await expect(page.getByTestId('series-table')).toContainText('2611000001');
});

test('přihlášení a odhlášení, chybné heslo', async ({ page }) => {
	await page.goto('/faktury');
	await expect(page).toHaveURL(/prihlaseni/);
	await page.getByLabel('E-mail').fill(demo.email);
	await page.getByLabel('Heslo').fill('spatne-heslo');
	await page.getByRole('button', { name: 'Přihlásit se' }).click();
	await expect(page.getByText('Nesprávný e-mail nebo heslo.')).toBeVisible();
	await page.getByLabel('Heslo').fill(demo.password);
	await page.getByRole('button', { name: 'Přihlásit se' }).click();
	// po přihlášení zpět na požadovanou stránku
	await expect(page).toHaveURL(/faktury/);
	await page.getByRole('link', { name: 'Odhlásit' }).click();
	await expect(page.getByText('Byli jste odhlášeni.')).toBeVisible();
	await page.goto('/faktury');
	await expect(page).toHaveURL(/prihlaseni/);
});

test('„zůstat přihlášen“ nastaví trvalou cookie session, jinak platí do zavření prohlížeče', async ({ page, context }) => {
	await login(page);
	let session = (await context.cookies()).find((c) => c.name === 'fakturace');
	expect(session?.expires).toBe(-1);
	await page.getByRole('link', { name: 'Odhlásit' }).click();

	await login(page, demo.email, demo.password, true);
	session = (await context.cookies()).find((c) => c.name === 'fakturace');
	expect(session?.expires ?? 0).toBeGreaterThan(Date.now() / 1000 + 29 * 86400);
	// „restart prohlížeče“: nový kontext jen s trvalými cookies
	const persisted = (await context.cookies()).filter((c) => c.expires > 0);
	const browser = context.browser();
	if (browser) {
		const restarted = await browser.newContext();
		await restarted.addCookies(persisted);
		const p2 = await restarted.newPage();
		await p2.goto('/');
		await expect(p2.getByRole('heading', { name: 'Přehled' })).toBeVisible();
		await restarted.close();
	}
});
