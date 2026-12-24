import { expect, test, type Page } from '@playwright/test';
import { login } from '../support/app';

/**
 * Content-Security-Policy (config/common.neon http.csp) nerozbije UI: hlavní stránky demo účtu včetně editoru HTML
 * šablony (Jodit), náhledu e-mailu (srcdoc iframe) a detailů dokladů bez jediného porušení CSP; bezpečnostní hlavičky.
 */
function collectViolations(page: Page): string[] {
	const violations: string[] = [];
	page.on('console', (message) => {
		if (/Content Security Policy|Refused to (load|execute|apply|evaluate|frame|connect)/i.test(message.text())) {
			violations.push(`${page.url()}: ${message.text()}`);
		}
	});
	return violations;
}

test('CSP a bezpečnostní hlavičky: hlavní stránky bez porušení', async ({ page }) => {
	test.setTimeout(120_000);
	const violations = collectViolations(page);
	const response = await page.goto('/prihlaseni');
	const headers = response?.headers() ?? {};
	expect(headers['content-security-policy']).toContain("script-src 'self' 'unsafe-eval'");
	expect(headers['content-security-policy']).toContain("frame-ancestors 'none'");
	expect(headers['x-content-type-options']).toBe('nosniff');
	expect(headers['referrer-policy']).toBe('strict-origin-when-cross-origin');
	expect(headers['x-frame-options']).toBe('DENY');

	await login(page);
	const pages = ['/', '/faktury', '/faktury/nova', '/kontakty', '/kontakty/novy', '/prijate-doklady', '/prijate-doklady/novy',
		'/banka', '/vyzvy', '/pravidelne/nova', '/prijmy-a-vydaje?year=2025', '/penezni-denik?year=2026&month=2', '/dane',
		'/dph?period=2026-Q1', '/nastaveni/firma', '/nastaveni/emaily', '/nastaveni/emaily/invoice_issued', '/nastaveni/rady',
		'/nastaveni/pravidla', '/migrace', '/ucet/zabezpeceni'];
	for (const url of pages) {
		await page.goto(url);
		await page.waitForLoadState('networkidle');
	}
	// Jodit (editor HTML šablony) se inicializoval i se CSP
	await page.goto('/nastaveni/emaily/invoice_issued');
	await expect(page.locator('.jodit-container').first()).toBeVisible();
	// detail faktury a přijatého dokladu (náhled PDF, historie e-mailů), má-li demo účet nějaké
	for (const [url, table] of [['/faktury', 'invoice-table'], ['/prijate-doklady', 'received-table']]) {
		await page.goto(url);
		const links = page.getByTestId(table).locator('tbody tr a');
		if (await links.count() > 0) {
			await links.first().click();
			await page.waitForLoadState('networkidle');
		}
	}
	expect(violations).toEqual([]);
});
