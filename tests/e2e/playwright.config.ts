import { defineConfig, devices } from '@playwright/test';

// E2E proti instanci app-e2e (DB fakturace_e2e z migrací + seed, pevný čas 1. 3. 2026) – make e2e
export default defineConfig({
	testDir: '.',
	testMatch: ['specs/**/*.spec.ts', 'screenshots.spec.ts'],
	fullyParallel: false,
	workers: 1,
	retries: 0,
	// v CI (GitHub Actions) navíc JUnit report v artefaktu
	reporter: process.env.CI
		? [['list'], ['html', { open: 'never' }], ['junit', { outputFile: 'test-results/junit.xml' }]]
		: [['list'], ['html', { open: 'never' }]],
	use: {
		baseURL: process.env.BASE_URL ?? 'http://app-e2e',
		locale: 'cs-CZ',
		timezoneId: 'Europe/Prague',
		viewport: { width: 1280, height: 900 },
		trace: 'retain-on-failure',
	},
	projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 900 } } }],
});
