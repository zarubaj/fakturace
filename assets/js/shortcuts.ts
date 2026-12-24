// Klávesové zkratky: n = nová faktura, / = hledání (mimo vstupní pole).
export function initShortcuts(): void {
	document.addEventListener('keydown', (event) => {
		const target = event.target as HTMLElement;
		if (event.ctrlKey || event.metaKey || event.altKey || target.closest('input, textarea, select, [contenteditable], dialog[open]')) {
			return;
		}
		if (event.key === 'n') {
			const link = document.querySelector<HTMLAnchorElement>('[data-shortcut="new-invoice"]');
			if (link) {
				event.preventDefault();
				link.click();
			}
		} else if (event.key === '/') {
			const search = document.querySelector<HTMLInputElement>('[data-shortcut="search"]');
			if (search) {
				event.preventDefault();
				search.focus();
			}
		}
	});
}
