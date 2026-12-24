// Frontend: zdroje v assets/, build do www/build (manifest čte nette/assets, {asset 'app.ts'} v Latte).
// Vývoj: make assets-dev (dev server, HMR, reload při změně šablon), build: make assets.
import { defineConfig } from 'vite';
import nette from '@nette/vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// adresa dev serveru pro prohlížeč: za Traefikem např. https://fakturace-vite.dev.example.cz (VITE_ORIGIN)
const origin = new URL(process.env.VITE_ORIGIN ?? 'http://localhost:5173');
// aplikace běží na jiné doméně než dev server – skripty z něj načítá přes CORS
const appOrigin = process.env.VITE_APP_ORIGIN;

export default defineConfig({
	plugins: [
		nette({
			entry: 'app.ts',
			refresh: ['app/**/*.latte'],
		}),
		tailwindcss(),
	],
	build: {
		outDir: '../www/build',
		emptyOutDir: true,
	},
	server: {
		host: '0.0.0.0',
		port: 5173,
		strictPort: true,
		origin: origin.origin,
		allowedHosts: [origin.hostname],
		...(appOrigin ? { cors: { origin: appOrigin } } : {}),
		hmr: {
			protocol: origin.protocol === 'https:' ? 'wss' : 'ws',
			host: origin.hostname,
			clientPort: Number(origin.port || (origin.protocol === 'https:' ? 443 : 80)),
		},
	},
});
