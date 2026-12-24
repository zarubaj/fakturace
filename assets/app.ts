// Jediný entry frontendu: Naja (AJAX, snippety, history), nette-forms (klientská validace), Alpine (dialogy, živý součet),
// ARES u IČO, passkey (WebAuthn).
import './css/app.css';
import naja from 'naja';
import netteForms from 'nette-forms';
import Alpine from 'alpinejs';
import { initActions } from './js/actions';
import { initAres } from './js/ares';
import { initHtmlEditors } from './js/htmlEditor';
import { invoiceEditor } from './js/invoiceEditor';
import { initPasskeys } from './js/passkey';
import { initShortcuts } from './js/shortcuts';
import { initTheme } from './js/theme';

declare global {
	interface Window {
		Alpine: typeof Alpine;
	}
}

initTheme();
initActions();

naja.formsHandler.netteForms = netteForms;

// chyby klientské validace u polí (stejně jako serverové), ne v modálním okně
netteForms.showFormErrors = (form: HTMLFormElement, errors: { element: HTMLElement; message: string }[]): void => {
	form.querySelectorAll('.field-error[data-client]').forEach((el) => el.remove());
	form.querySelectorAll('.has-error[data-client]').forEach((el) => {
		el.classList.remove('has-error');
		el.removeAttribute('data-client');
	});
	for (const { element, message } of errors) {
		const field = element.closest<HTMLElement>('td, .col-span-6, div') ?? element.parentElement;
		if (!field || field.querySelector(`.field-error[data-client][data-for="${element.id}"]`)) {
			continue;
		}
		const p = document.createElement('p');
		p.className = 'field-error';
		p.dataset.client = '';
		p.dataset.for = element.id;
		p.textContent = message;
		field.append(p);
		element.classList.add('has-error');
		element.setAttribute('data-client', '');
	}
	errors[0]?.element.focus();
};
document.addEventListener('DOMContentLoaded', () => {
	naja.initialize();
	netteForms.initOnLoad();
	initShortcuts();
	initAres();
	initPasskeys();
	initHtmlEditors(document);
	// dialog s chybami formuláře (nebo vyžádaný parametrem) se po načtení otevře znovu
	document.querySelectorAll<HTMLDialogElement>('dialog[data-open-on-load]').forEach((dialog) => dialog.showModal());
});

// po překreslení snippetu znovu inicializovat Alpine komponenty ve vloženém HTML
naja.snippetHandler.addEventListener('afterUpdate', (event) => {
	Alpine.initTree(event.detail.snippet as HTMLElement);
	initHtmlEditors(event.detail.snippet as HTMLElement);
});

// po úspěšném AJAX formuláři v dialogu ho server zavře přes payload.closeDialog
naja.addEventListener('success', (event) => {
	const id = (event.detail.payload as { closeDialog?: string } | undefined)?.closeDialog;
	if (id) {
		document.querySelector<HTMLDialogElement>(`dialog#${CSS.escape(id)}`)?.close();
	}
});

Alpine.data('invoiceEditor', invoiceEditor);
window.Alpine = Alpine;
Alpine.start();
