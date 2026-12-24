// Editor faktury: okamžitý orientační součet v prohlížeči, po krátké pauze ho nahradí výpočet serveru
// (preview_invoice_totals – stejný DocumentCalculator jako uložení, i DPH a zaokrouhlení). Stav vůči DPH k DUZP
// (z intervalů registrace) řídí blok DPH a sazby položek; přijatý doklad má sazby vždy a server nevolá.

type VatStatus = 'none' | 'identified' | 'payer';

interface VatInterval {
	status: VatStatus;
	from: string;
	to: string | null;
}

interface InvoiceEditor {
	currency: string;
	rounding: Record<string, string>;
	vatIntervals: VatInterval[] | null;
	vatLabels: Record<string, string>;
	vatStatusTemplate: string;
	vatStatus: VatStatus;
	vatStatusText: string;
	vatMode: string;
	withRates: boolean;
	total: string;
	subtotal: string;
	vatTotal: string;
	previewTimer: number | undefined;
	previewSeq: number;
	$el: HTMLElement;
	init(): void;
	recalculate(): void;
	preview(): void;
}

interface PreviewItem {
	lineTotalWithVat: string;
}

interface PreviewResponse {
	ok: boolean;
	totals?: { currency: string; subtotal: string; vatTotal: string; total: string; vatMode: string; items: PreviewItem[] };
}

/** pauza po poslední změně, než se zeptáme serveru (ms) */
const PreviewDelay = 300;

function parse(value: string): number {
	const number = Number(value.replace(/\s/g, '').replace(',', '.'));
	return Number.isFinite(number) ? number : 0;
}

function value(row: HTMLElement, name: string): string {
	return row.querySelector<HTMLInputElement>(`[data-item="${name}"]`)?.value ?? '0';
}

/** stav k datu YYYY-MM-DD podle intervalů registrace (stejné pravidlo jako Company::vatStatusAt) */
export function vatStatusAt(intervals: VatInterval[], day: string): VatStatus {
	const found = intervals.find((i) => i.from <= day && (i.to === null || day <= i.to));
	return found ? found.status : 'none';
}

export function invoiceEditor(
	currency: string,
	rounding: Record<string, string>,
	vatIntervals: VatInterval[] | null = null,
	vatLabels: Record<string, string> = {},
	vatStatusTemplate = '',
): Omit<InvoiceEditor, '$el'> {
	return {
		currency,
		rounding,
		vatIntervals,
		vatLabels,
		vatStatusTemplate,
		vatStatus: 'none',
		vatStatusText: '',
		vatMode: '',
		// přijatý doklad (bez intervalů) počítá sazby vždy
		withRates: vatIntervals === null,
		total: '',
		subtotal: '',
		vatTotal: '',
		previewTimer: undefined,
		previewSeq: 0,

		init(this: InvoiceEditor): void {
			this.vatMode = this.$el.querySelector<HTMLSelectElement>('[data-vat-mode]')?.value ?? '';
			this.recalculate();
			this.$el.addEventListener('input', () => this.recalculate());
			this.$el.addEventListener('change', () => this.recalculate());
		},

		recalculate(this: InvoiceEditor): void {
			if (this.vatIntervals !== null) {
				const day = this.$el.querySelector<HTMLInputElement>('[data-taxable-supply-date]')?.value
					|| this.$el.querySelector<HTMLInputElement>('[data-issue-date]')?.value || '';
				this.vatStatus = day === '' ? 'none' : vatStatusAt(this.vatIntervals, day);
				const czechDate = day.split('-').reverse().map((p) => String(Number(p))).join('. ');
				this.vatStatusText = day === ''
					? ''
					: this.vatStatusTemplate.replace('%date%', czechDate).replace('%status%', this.vatLabels[this.vatStatus] ?? this.vatStatus);
				this.withRates = this.vatStatus === 'payer' && (this.vatMode === '' || this.vatMode === 'with_vat');
			}
			// měna z výběru v editoru (data-currency), jinak výchozí
			this.currency = this.$el.querySelector<HTMLSelectElement>('[data-currency]')?.value || this.currency;
			const format = (cents: number): string =>
				new Intl.NumberFormat('cs-CZ', { style: 'currency', currency: this.currency }).format(cents / 100);
			// sazba DPH na řádku, ceny bez DPH (daň se přičte) nebo s DPH (data-prices-include-vat, jen přijaté doklady)
			const includesVat = this.$el.querySelector<HTMLInputElement>('[data-prices-include-vat]')?.checked ?? false;
			let sum = 0;
			this.$el.querySelectorAll<HTMLElement>('[data-item-row]').forEach((row) => {
				// haléře jako celé číslo – bez chyb plovoucí čárky při sčítání
				let cents = Math.round(parse(value(row, 'quantity')) * parse(value(row, 'unitPrice')) * 100);
				const rate = row.querySelector<HTMLSelectElement>('[data-item="vatRate"]')?.value;
				if (this.withRates && rate !== undefined && rate !== 'none' && rate !== '' && !includesVat) {
					cents += Math.round((cents * Number(rate)) / 100);
				}
				sum += cents;
				const output = row.querySelector<HTMLElement>('[data-item="lineTotal"]');
				if (output) {
					output.textContent = format(cents);
				}
			});
			const method = this.$el.querySelector<HTMLSelectElement>('[data-payment-method]');
			if (method && this.rounding[method.value] === 'whole_currency') {
				sum = Math.round(sum / 100) * 100;
			}
			this.total = format(sum);
			this.subtotal = '';
			this.vatTotal = '';
			// výpočet serveru jen u vydaných dokladů (formulář s data-preview, signál = tlačítko preview formuláře)
			if (this.$el.dataset.preview !== undefined) {
				window.clearTimeout(this.previewTimer);
				this.previewTimer = window.setTimeout(() => this.preview(), PreviewDelay);
			}
		},

		preview(this: InvoiceEditor): void {
			const form = this.$el as HTMLFormElement;
			const data = new FormData(form);
			data.append('preview', '1');
			const seq = ++this.previewSeq;
			fetch(form.action, { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
				.then((response) => (response.ok ? (response.json() as Promise<PreviewResponse>) : null))
				.then((json) => {
					// odpověď na starší stav formuláře ignorujeme; chyba vstupu = zůstane orientační součet
					if (seq !== this.previewSeq || !json?.ok || !json.totals) {
						return;
					}
					const t = json.totals;
					const format = (amount: string): string =>
						new Intl.NumberFormat('cs-CZ', { style: 'currency', currency: t.currency }).format(Number(amount));
					this.total = format(t.total);
					this.subtotal = t.vatMode === 'none' ? '' : format(t.subtotal);
					this.vatTotal = t.vatMode === 'none' ? '' : format(t.vatTotal);
					const outputs = this.$el.querySelectorAll<HTMLElement>('[data-item-row] [data-item="lineTotal"]');
					if (outputs.length === t.items.length) {
						outputs.forEach((output, i) => {
							output.textContent = format(t.items[i].lineTotalWithVat);
						});
					}
				})
				.catch(() => undefined);
		},
	};
}
