// Deklarativní akce místo inline obsluhy on* – CSP nepovoluje 'unsafe-inline' (config/common.neon http.csp):
//   data-confirm="otázka"      potvrzení před kliknutím (odkaz, tlačítko; i AJAX odkaz Naja)
//   data-dialog-open="id"      otevře <dialog id="…"> (showModal)
//   data-dialog-close          zavře nejbližší <dialog>
//   data-submit-on-change      změna pole odešle jeho formulář (filtry)
export function initActions(): void {
	// capture: potvrzení proběhne dřív než obsluha Naja / nette-forms na prvku
	document.addEventListener('click', (event) => {
		const target = event.target as HTMLElement;
		const confirmable = target.closest<HTMLElement>('[data-confirm]');
		if (confirmable && !window.confirm(confirmable.dataset.confirm ?? '')) {
			event.preventDefault();
			event.stopImmediatePropagation();
			return;
		}
		const opener = target.closest<HTMLElement>('[data-dialog-open]');
		if (opener) {
			document.querySelector<HTMLDialogElement>(`dialog#${CSS.escape(opener.dataset.dialogOpen ?? '')}`)?.showModal();
		}
		if (target.closest('[data-dialog-close]')) {
			target.closest('dialog')?.close();
		}
	}, true);
	document.addEventListener('change', (event) => {
		const field = (event.target as HTMLElement).closest<HTMLInputElement | HTMLSelectElement>('[data-submit-on-change]');
		field?.form?.requestSubmit();
	});
}
