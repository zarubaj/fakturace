import { createHmac } from 'node:crypto';
import { expect, type CDPSession, type Page } from '@playwright/test';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';

export const demo = { email: 'demo@example.invalid', password: 'demo-heslo-123' };

let counter = 0;

/** unikátní e-mail pro registraci v rámci běhu */
export function uniqueEmail(prefix = 'e2e'): string {
	return `${prefix}-${Date.now()}-${++counter}@example.invalid`;
}

export async function login(page: Page, email = demo.email, password = demo.password, remember = false): Promise<void> {
	await page.goto('/prihlaseni');
	await page.getByLabel('E-mail').fill(email);
	await page.getByLabel('Heslo').fill(password);
	if (remember) {
		await page.getByLabel(/Zůstat přihlášen/).check();
	}
	await page.getByRole('button', { name: 'Přihlásit se' }).click();
	await expect(page.getByRole('heading', { name: 'Přehled' })).toBeVisible();
}

/** registrace přes průvodce (účet + uživatel + firma) a bankovní účet – čistá firma s řadou od 1 */
export async function registerWithBank(page: Page, name = 'Eva Testová', ico = '11223344'): Promise<string> {
	const email = uniqueEmail();
	await page.goto('/registrace');
	await page.getByLabel('Jméno a příjmení').fill(name);
	await page.getByLabel('E-mail').fill(email);
	await page.getByLabel('Heslo').fill('heslo-heslo-123');
	await page.getByRole('button', { name: 'Pokračovat' }).click();
	await page.getByLabel('Jméno a příjmení / název').fill(name);
	await page.getByLabel('IČO').fill(ico);
	await page.getByLabel('Ulice a číslo').fill('Testovací 1');
	await page.getByLabel('Město').fill('Praha');
	await page.getByLabel('PSČ').fill('110 00');
	await page.getByRole('button', { name: 'Založit účet' }).click();
	await expect(page.getByText('Účet je založený')).toBeVisible();
	await addBankAccount(page);
	return email;
}

export async function addBankAccount(page: Page): Promise<void> {
	await page.goto('/nastaveni/ucty/novy');
	await page.getByLabel('Název').fill('mBank');
	await page.getByLabel('Číslo účtu').fill('670100-2212345678');
	await page.getByLabel('Kód banky').fill('6210');
	await page.getByLabel('Výchozí účet').check();
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByText('CZ1062106701002212345678')).toBeVisible();
}

export interface Item {
	name: string;
	quantity: string;
	unitPrice: string;
}

/** koncept v editoru s inline odběratelem; vrací URL detailu */
export async function createDraft(page: Page, customer: string, items: Item[], issueDate?: string, dueDate?: string): Promise<void> {
	await page.goto('/faktury/nova');
	await page.getByTestId('inline-customer').getByLabel('Název / jméno').fill(customer);
	if (issueDate) {
		await page.getByLabel('Vystaveno').fill(issueDate);
	}
	if (dueDate) {
		await page.getByLabel('Splatnost').fill(dueDate);
	}
	for (const [i, item] of items.entries()) {
		if (i > 0) {
			await page.getByRole('button', { name: 'Přidat položku' }).click();
			await expect(page.locator(`[name="items[${i}][name]"]`)).toBeVisible();
		}
		await page.locator(`[name="items[${i}][name]"]`).fill(item.name);
		await page.locator(`[name="items[${i}][quantity]"]`).fill(item.quantity);
		await page.locator(`[name="items[${i}][unitPrice]"]`).fill(item.unitPrice);
	}
}

/** vystavení z detailu konceptu (potvrzovací dialog s náhledem čísla) */
export async function issueFromEditor(page: Page, expectedNumber: string): Promise<void> {
	await page.getByRole('button', { name: 'Uložit a vystavit' }).click();
	const dialog = page.locator('#issue-dialog');
	await expect(dialog).toBeVisible();
	await expect(dialog.getByTestId('next-number')).toContainText(expectedNumber);
	await dialog.getByRole('button', { name: 'Vystavit fakturu' }).click();
	await expect(page.getByTestId('invoice-number')).toHaveText(`Faktura ${expectedNumber}`);
}

/** text PDF (pdfjs) */
export async function pdfText(buffer: Buffer): Promise<string> {
	const pdf = await getDocument({ data: new Uint8Array(buffer) }).promise;
	let text = '';
	for (let i = 1; i <= pdf.numPages; i++) {
		const content = await (await pdf.getPage(i)).getTextContent();
		text += content.items.map((item) => ('str' in item ? item.str : '')).join(' ') + '\n';
	}
	return text.replace(/[\s ]+/g, ' ');
}

/** čas serveru app-e2e (FixedClock 1. 3. 2026 12:00 Europe/Prague) v sekundách */
export const serverTime = Date.UTC(2026, 2, 1, 11, 0, 0) / 1000;

/** kód TOTP (RFC 6238, SHA-1, 6 číslic, 30 s) z klíče v base32 – „ověřovací aplikace“ testu */
export function totp(secret: string, time = serverTime): string {
	const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	let bits = '';
	for (const char of secret.replace(/[\s=]/g, '').toUpperCase()) {
		bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
	}
	const key = Buffer.from((bits.match(/.{8}/g) ?? []).map((b) => parseInt(b, 2)));
	const counter = Buffer.alloc(8);
	counter.writeBigUInt64BE(BigInt(Math.floor(time / 30)));
	const hmac = createHmac('sha1', key).update(counter).digest();
	const offset = hmac[hmac.length - 1] & 0x0f;
	return ((hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).toString().padStart(6, '0');
}

/** virtuální authenticator Chromia (platformní, s ověřením uživatele) – passkey bez skutečného zařízení */
export async function virtualAuthenticator(page: Page): Promise<CDPSession> {
	const cdp = await page.context().newCDPSession(page);
	await cdp.send('WebAuthn.enable');
	await cdp.send('WebAuthn.addVirtualAuthenticator', {
		options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true },
	});
	return cdp;
}

/** Mailpit (sdílený SMTP pro vývoj a E2E): zprávy přes REST API, hledání podle předmětu */
export const mailpitUrl = process.env.MAILPIT_URL ?? 'http://mailpit:8025';

export interface MailpitMessage {
	ID: string;
	Subject: string;
	To: { Address: string }[];
	Cc: { Address: string }[];
	Attachments: number;
}

export interface MailpitPart {
	FileName: string;
	ContentType: string;
	ContentID?: string;
}

export async function mailpitSearch(query: string): Promise<MailpitMessage[]> {
	const response = await fetch(`${mailpitUrl}/api/v1/search?query=${encodeURIComponent(query)}&limit=50`);
	if (!response.ok) {
		throw new Error(`Mailpit ${response.status}`);
	}
	const data = (await response.json()) as { messages: MailpitMessage[] };
	return data.messages;
}

/** počká, až Mailpit přijme zprávu odpovídající dotazu (např. subject:"Faktura 2611000001") */
export async function mailpitWait(query: string, timeoutMs = 15_000): Promise<MailpitMessage> {
	const start = Date.now();
	while (Date.now() - start < timeoutMs) {
		const found = await mailpitSearch(query);
		if (found.length > 0) {
			return found[0];
		}
		await new Promise((resolve) => setTimeout(resolve, 500));
	}
	throw new Error(`Mailpit: zpráva „${query}“ nedorazila do ${timeoutMs} ms`);
}

/** detail zprávy: přílohy a vložené obrázky (QR platba s Content-ID) */
export async function mailpitMessage(id: string): Promise<{ attachments: MailpitPart[]; inline: MailpitPart[] }> {
	const response = await fetch(`${mailpitUrl}/api/v1/message/${id}`);
	const data = (await response.json()) as { Attachments?: MailpitPart[]; Inline?: MailpitPart[] };
	return { attachments: data.Attachments ?? [], inline: data.Inline ?? [] };
}
