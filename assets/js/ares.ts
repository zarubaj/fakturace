// ARES: tlačítko u IČO (data-ares-lookup) načte subjekt signálem aresLookup! a doplní pole téhož formuláře
// (stejné názvy polí, v kontejneru i s prefixem, např. customer[name]). Prázdné údaje z rejstříku pole nemažou.

interface RegistrySubject {
	[field: string]: string | boolean | null;
}

const Fields = ['name', 'legalForm', 'dic', 'street', 'city', 'zip', 'country', 'registryText'];

export function initAres(): void {
	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest<HTMLButtonElement>('[data-ares-lookup]');
		if (button) {
			event.preventDefault();
			void lookup(button);
		}
	});
	// Enter v poli IČO s tlačítkem ARES formulář neodešle, ale načte údaje
	document.addEventListener('keydown', (event) => {
		const input = event.target as HTMLElement;
		if (event.key === 'Enter' && input instanceof HTMLInputElement && input.id) {
			const button = document.querySelector<HTMLButtonElement>(`[data-ares-input="${CSS.escape(input.id)}"]`);
			if (button) {
				event.preventDefault();
				void lookup(button);
			}
		}
	});
}

async function lookup(button: HTMLButtonElement): Promise<void> {
	const input = document.getElementById(button.dataset.aresInput ?? '') as HTMLInputElement | null;
	const status = document.querySelector<HTMLElement>(`[data-ares-status="${CSS.escape(button.dataset.aresInput ?? '')}"]`);
	if (!input?.form || !button.dataset.aresUrl) {
		return;
	}
	const url = new URL(button.dataset.aresUrl, window.location.href);
	url.searchParams.set('ico', input.value.replace(/\s+/g, ''));
	button.disabled = true;
	setStatus(status, '', false);
	try {
		const response = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
		const data = (await response.json()) as { subject?: RegistrySubject; error?: string };
		if (!data.subject) {
			setStatus(status, data.error ?? '', true);
			return;
		}
		fill(input, data.subject);
		setStatus(status, status?.dataset.aresLoaded ?? '', false);
	} catch {
		setStatus(status, status?.dataset.aresFailed ?? '', true);
	} finally {
		button.disabled = false;
	}
}

function fill(icoInput: HTMLInputElement, subject: RegistrySubject): void {
	const form = icoInput.form as HTMLFormElement;
	// customer[ico] → prefix „customer“
	const prefix = icoInput.name.endsWith('[ico]') ? icoInput.name.slice(0, -'[ico]'.length) : '';
	icoInput.value = String(subject.ico ?? icoInput.value);
	for (const field of Fields) {
		const value = subject[field];
		if (value === null || value === undefined || value === '') {
			continue;
		}
		const element = form.elements.namedItem(prefix ? `${prefix}[${field}]` : field);
		if (element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement || element instanceof HTMLSelectElement) {
			element.value = String(value);
			// Alpine (x-model) a klientská validace
			element.dispatchEvent(new Event('input', { bubbles: true }));
			element.dispatchEvent(new Event('change', { bubbles: true }));
		}
	}
	// plátce DPH z ARES (kontakt: select vatPayer – ano / ne / neznámo)
	const vatPayer = form.elements.namedItem(prefix ? `${prefix}[vatPayer]` : 'vatPayer');
	if (vatPayer instanceof HTMLSelectElement && typeof subject.vatRegistered === 'boolean') {
		vatPayer.value = subject.vatRegistered ? '1' : '0';
	}
}

function setStatus(status: HTMLElement | null, text: string, error: boolean): void {
	if (!status) {
		return;
	}
	status.textContent = text;
	status.classList.toggle('field-error', error);
	status.classList.toggle('field-hint', !error);
}
