// Tmavý režim: výchozí podle prefers-color-scheme, přepínač v hlavičce ukládá volbu do localStorage.
const key = 'theme';

function apply(theme: string | null): void {
	const dark = theme === 'dark' || (theme === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
	document.documentElement.classList.toggle('dark', dark);
}

function stored(): string | null {
	try {
		return localStorage.getItem(key);
	} catch {
		return null;
	}
}

export function initTheme(): void {
	apply(stored());
	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest('[data-theme-toggle]');
		if (!button) {
			return;
		}
		const next = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
		try {
			localStorage.setItem(key, next);
		} catch {
			// bez úložiště jen pro tuto stránku
		}
		apply(next);
	});
}
