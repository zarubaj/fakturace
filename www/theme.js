// tmavý režim ještě před vykreslením (bez probliknutí) – samostatný soubor kvůli CSP (script-src bez 'unsafe-inline')
try {
	var t = localStorage.getItem('theme');
	if (t === 'dark' || (t === null && window.matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
} catch (e) {}
